<?php

namespace App\Messaging;

use App\Bot\ChatbotEngine;
use App\Bot\IntentDetector;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\SenderType;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationEntry;
use App\Models\Message;
use App\Support\Phone;
use App\WhatsApp\Data\InboundMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Procesa los mensajes que llegan a un canal: los registra en su conversación, avisa al sistema de la empresa,
 * atiende las bajas y deja que el bot responda (si el canal tiene un rol asignado).
 */
class InboundMessageService
{
    public function __construct(
        private ChatbotEngine $chatbot,
        private ConversationService $conversations,
        private MessageSender $sender,
        private TextRenderer $renderer,
        private TenantWebhooks $webhooks,
    ) {}

    public function receive(Channel $channel, InboundMessage $inbound): ?Message
    {
        // Idempotencia: los proveedores pueden reenviar el mismo webhook.
        if ($inbound->providerMessageId && Message::where('provider_message_id', $inbound->providerMessageId)->exists()) {
            return null;
        }

        $phone = Phone::normalize($inbound->from);
        if (! $phone || trim($inbound->body) === '') {
            return null;
        }

        [$conversation, $message, $isNew] = DB::transaction(function () use ($channel, $inbound, $phone) {
            // Solo identifica al contacto (para mostrarlo al asesor); nunca autoriza mostrar información sensible.
            $contact = Contact::where('tenant_id', $channel->tenant_id)->where('phone', $phone)->first();

            $conversation = Conversation::lockForUpdate()->firstOrNew(['channel_id' => $channel->id, 'phone' => $phone]);
            $isNew = ! $conversation->exists;
            if ($isNew) {
                $conversation->status = $channel->bot_role_id ? ConversationStatus::Bot : ConversationStatus::PendingAgent;
            }
            $conversation->fill([
                'contact_ref' => $conversation->contact_ref ?? $contact?->contact_ref,
                'contact_name' => $inbound->contactName ?: ($contact?->name ?? $conversation->contact_name),
                'last_message_at' => now(),
                'last_inbound_at' => now(),
                'last_message_preview' => Str::limit($inbound->body, 120),
                'unread_count' => $conversation->unread_count + 1,
            ])->save();

            $message = Message::create([
                'channel_id' => $channel->id,
                'conversation_id' => $conversation->id,
                'direction' => MessageDirection::Inbound,
                'sender_type' => SenderType::Customer,
                'phone' => $phone,
                'body' => $inbound->body,
                'provider' => $channel->provider,
                'provider_message_id' => $inbound->providerMessageId,
                'status' => MessageStatus::Received,
                'meta' => $inbound->type !== 'text' ? ['type' => $inbound->type] : null,
            ]);

            ConversationEntry::create([
                'conversation_id' => $conversation->id,
                'message_id' => $message->id,
                'type' => 'message',
                'sender_type' => SenderType::Customer,
                'body' => $inbound->body,
            ]);

            return [$conversation, $message, $isNew];
        });

        $conversation->setRelation('channel', $channel);
        if ($conversation->status === ConversationStatus::Closed) {
            $this->conversations->reopen($conversation);
        }

        $this->webhooks->dispatch($channel->tenant, 'message.received', [
            'message' => $message->setRelation('channel', $channel)->toPayload(),
            'conversation' => $this->conversations->payload($conversation),
            'is_new_conversation' => $isNew,
        ]);

        if ($this->isOptOut($channel, $inbound->body)) {
            $this->optOut($channel, $conversation);

            return $message;
        }

        $this->chatbot->handle($conversation->fresh(['channel.tenant', 'channel.botRole']), $inbound->body);

        return $message;
    }

    private function isOptOut(Channel $channel, string $body): bool
    {
        $keywords = array_filter(array_map(
            fn ($k) => IntentDetector::normalize($k),
            explode(',', (string) $channel->tenant->setting('opt_out_keywords', '')),
        ));

        return in_array(IntentDetector::normalize($body), $keywords, true);
    }

    /** El contacto pidió no recibir más mensajes masivos: se guarda en la lista de bajas y se avisa al sistema. */
    private function optOut(Channel $channel, Conversation $conversation): void
    {
        $contact = Contact::firstOrNew(['tenant_id' => $channel->tenant_id, 'phone' => $conversation->phone]);
        $contact->fill([
            'contact_ref' => $contact->contact_ref ?? $conversation->contact_ref,
            'name' => $contact->name ?? $conversation->contact_name,
            'opted_out_at' => now(),
        ])->save();

        $this->conversations->event($conversation, '🚫 El cliente solicitó la baja de mensajes masivos.');
        $text = $this->renderer->render((string) $channel->tenant->setting('opt_out_message'), $channel->tenant);
        $this->sender->replyInConversation($conversation, $text, SenderType::System);

        $this->webhooks->dispatch($channel->tenant, 'contact.opted_out', [
            'phone' => $conversation->phone,
            'contact_ref' => $contact->contact_ref,
            'conversation_id' => $conversation->id,
        ]);
    }
}
