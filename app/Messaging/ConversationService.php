<?php

namespace App\Messaging;

use App\Enums\ChatbotState;
use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Messaging\Data\Agent;
use App\Models\ChatbotSession;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\ConversationEntry;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Operaciones sobre conversaciones: transferencia a asesor, respuesta manual, notas, devolución al bot y cierre.
 * Los asesores son usuarios del sistema de cada empresa; el hub guarda su referencia y nombre.
 */
class ConversationService
{
    public function __construct(
        private MessageSender $sender,
        private TextRenderer $renderer,
        private TenantWebhooks $webhooks,
    ) {}

    /** El contacto pidió hablar con una persona: el bot deja de responder y se avisa al sistema de la empresa. */
    public function requestAgent(Conversation $conversation, string $reason = 'El cliente solicitó hablar con un asesor'): void
    {
        if (in_array($conversation->status, [ConversationStatus::PendingAgent, ConversationStatus::Assigned, ConversationStatus::InProgress], true)) {
            return;
        }

        DB::transaction(function () use ($conversation, $reason) {
            $conversation->forceFill(['status' => ConversationStatus::PendingAgent, 'agent_requested_at' => now(), 'assigned_agent_ref' => null, 'assigned_agent_name' => null])->save();
            $this->logAssignment($conversation, 'agent_requested', null, $reason);
            $this->event($conversation, '🙋 '.$reason.'. El bot dejó de responder.');
            ChatbotSession::where('conversation_id', $conversation->id)->update(['state' => ChatbotState::Idle, 'pending_intent' => null]);
        });

        $conversation->loadMissing('channel.tenant', 'channel.botRole');
        $channel = $conversation->channel;
        $open = BusinessHours::isOpen($channel->tenant);
        $text = (string) $channel->setting($open ? 'bot.agent_transfer_message' : 'bot.out_of_hours_message');
        $this->sender->replyInConversation($conversation, $this->renderer->render($text, $channel->tenant), SenderType::Bot);

        // El aviso no incluye información sensible: el sistema consulta la conversación si la necesita.
        $this->webhooks->dispatch($channel->tenant, 'conversation.handoff_requested', [
            'conversation' => $this->payload($conversation),
            'reason' => $reason,
            'within_business_hours' => $open,
        ]);
    }

    /**
     * Respuesta manual de un asesor. Fuera de la ventana de 24 h WhatsApp no admite texto libre.
     *
     * @throws RuntimeException
     */
    public function agentReply(Conversation $conversation, Agent $agent, string $body): Message
    {
        $conversation->loadMissing('channel');
        if (! $conversation->channel->isSimulated() && ! $conversation->withinServiceWindow()) {
            throw new RuntimeException('Han pasado más de 24 horas desde el último mensaje del cliente. WhatsApp solo permite enviar una plantilla aprobada fuera de la ventana de atención.');
        }

        $this->take($conversation, $agent);
        $conversation->forceFill(['unread_count' => 0])->save();

        return $this->sender->replyInConversation($conversation, $body, SenderType::Agent, $agent);
    }

    /** El asesor queda a cargo de la conversación (el bot deja de responder). */
    public function take(Conversation $conversation, Agent $agent): void
    {
        if ($conversation->status === ConversationStatus::InProgress && $conversation->assigned_agent_ref === $agent->ref && $conversation->assigned_agent_name === $agent->name) {
            return;
        }

        $this->logAssignment($conversation, 'taken', $agent);
        $this->event($conversation, "👤 {$agent->name} está atendiendo la conversación.");
        $conversation->forceFill([
            'status' => ConversationStatus::InProgress,
            'assigned_agent_ref' => $agent->ref,
            'assigned_agent_name' => $agent->name,
            'closed_at' => null,
        ])->save();
    }

    public function addNote(Conversation $conversation, Agent $agent, string $body): void
    {
        ConversationEntry::create([
            'conversation_id' => $conversation->id,
            'type' => 'note',
            'sender_type' => SenderType::Agent,
            'agent_name' => $agent->name,
            'body' => $body,
        ]);
    }

    /** El asesor devuelve la conversación al bot. */
    public function returnToBot(Conversation $conversation, Agent $agent, bool $notifyCustomer = true): void
    {
        DB::transaction(function () use ($conversation, $agent) {
            $conversation->forceFill(['status' => ConversationStatus::Bot, 'assigned_agent_ref' => null, 'assigned_agent_name' => null, 'agent_requested_at' => null, 'closed_at' => null])->save();
            $this->logAssignment($conversation, 'returned_to_bot', $agent);
            $this->event($conversation, "🤖 {$agent->name} devolvió la conversación al bot.");
            ChatbotSession::where('conversation_id', $conversation->id)->update(['state' => ChatbotState::Idle, 'pending_intent' => null]);
        });

        if ($notifyCustomer) {
            $conversation->loadMissing('channel.tenant', 'channel.botRole');
            $text = (string) $conversation->channel->setting('bot.returned_to_bot_message');
            $this->sender->replyInConversation($conversation, $this->renderer->render($text, $conversation->channel->tenant), SenderType::Bot);
        }
    }

    public function close(Conversation $conversation, Agent $agent): void
    {
        DB::transaction(function () use ($conversation, $agent) {
            $conversation->forceFill(['status' => ConversationStatus::Closed, 'closed_at' => now(), 'unread_count' => 0])->save();
            $this->logAssignment($conversation, 'closed', $agent);
            $this->event($conversation, "✅ {$agent->name} cerró la conversación.");
            ChatbotSession::where('conversation_id', $conversation->id)->update([
                'state' => ChatbotState::Idle, 'pending_intent' => null, 'contact_ref' => null, 'verified_at' => null, 'verification_expires_at' => null,
            ]);
        });
    }

    /** Un mensaje nuevo reabre una conversación cerrada: vuelve al bot (o queda pendiente de asesor si el canal no tiene bot). */
    public function reopen(Conversation $conversation): void
    {
        $conversation->loadMissing('channel');
        $status = $conversation->channel->bot_role_id ? ConversationStatus::Bot : ConversationStatus::PendingAgent;
        $conversation->forceFill(['status' => $status, 'closed_at' => null, 'assigned_agent_ref' => null, 'assigned_agent_name' => null])->save();
        $this->logAssignment($conversation, 'reopened');
        $this->event($conversation, '↩️ La conversación se reabrió por un nuevo mensaje del cliente.');
    }

    public function event(Conversation $conversation, string $body): void
    {
        ConversationEntry::create([
            'conversation_id' => $conversation->id,
            'type' => 'event',
            'sender_type' => SenderType::System,
            'body' => $body,
        ]);
    }

    public function logAssignment(Conversation $conversation, string $action, ?Agent $agent = null, ?string $notes = null): void
    {
        ConversationAssignment::create([
            'conversation_id' => $conversation->id,
            'action' => $action,
            'agent_ref' => $agent?->ref,
            'agent_name' => $agent?->name,
            'notes' => $notes,
        ]);
    }

    /** Representación pública (API y webhooks). */
    public function payload(Conversation $conversation): array
    {
        return $conversation->toPayload();
    }
}
