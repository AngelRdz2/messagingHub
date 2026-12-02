<?php

namespace App\Messaging;

use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Messaging\Data\Agent;
use App\Messaging\Exceptions\MessageRejected;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationEntry;
use App\Models\Message;
use App\Support\Phone;
use Illuminate\Support\Str;

/**
 * Mensajes que los sistemas envían por la API (POST /v1/messages). Aplica las reglas antes de encolar:
 *  - type "campaign": no se envía a contactos dados de baja.
 *  - Fuera de la ventana de 24 h WhatsApp exige una plantilla aprobada (campo template).
 *  - idempotency_key: repetir la misma petición devuelve el mismo mensaje sin enviarlo dos veces.
 */
class OutboundMessageService
{
    public function __construct(
        private MessageSender $sender,
        private ConversationService $conversations,
    ) {}

    /**
     * @param  array<string, mixed>  $data  datos validados de la petición
     *
     * @throws MessageRejected
     */
    public function send(Channel $channel, array $data): Message
    {
        $phone = Phone::normalize((string) $data['to']) ?? throw new MessageRejected('invalid_phone', 'El número de teléfono no es válido.');
        $key = $data['idempotency_key'] ?? null;

        if ($key !== null && ($existing = Message::where('channel_id', $channel->id)->where('idempotency_key', $key)->first())) {
            return $existing;
        }

        $type = $data['type'] ?? 'direct';
        $contact = Contact::where('tenant_id', $channel->tenant_id)->where('phone', $phone)->first();
        if ($type === 'campaign' && $contact?->opted_out_at !== null) {
            throw new MessageRejected('opted_out', 'El contacto pidió la baja de mensajes masivos.');
        }

        $template = $this->template($data['template'] ?? null);
        $conversation = Conversation::where('channel_id', $channel->id)->where('phone', $phone)->first();
        if (! $channel->isSimulated() && ! ($conversation?->withinServiceWindow() ?? false) && $template === null) {
            throw new MessageRejected('outside_service_window', 'El contacto no ha escrito en las últimas 24 horas: WhatsApp solo permite iniciar la conversación con una plantilla aprobada (campo template).');
        }

        if (! empty($data['contact_ref'])) {
            $contact = $this->linkContact($channel, $phone, (string) $data['contact_ref'], $data['contact_name'] ?? null);
        }

        $agent = Agent::fromArray($data['agent'] ?? null);
        $attributes = [
            'template' => $template,
            'metadata' => $data['metadata'] ?? null,
            'meta' => ['via_api' => true, 'type' => $type],
            'agent_ref' => $agent?->ref,
            'agent_name' => $agent?->name,
        ];

        // Mensajes directos (p. ej. desde la ficha del cliente): quedan en la conversación para que la respuesta llegue a la bandeja.
        if ($data['record_in_conversation'] ?? false) {
            $conversation ??= Conversation::firstOrCreate(
                ['channel_id' => $channel->id, 'phone' => $phone],
                ['status' => $channel->bot_role_id ? ConversationStatus::Bot : ConversationStatus::PendingAgent, 'contact_ref' => $contact?->contact_ref, 'contact_name' => $contact?->name],
            );
            $conversation->setRelation('channel', $channel);
            if ($conversation->status === ConversationStatus::Closed) {
                $this->conversations->reopen($conversation);
            }
            if ($agent) {
                $this->conversations->take($conversation, $agent);
            }
            $attributes['conversation_id'] = $conversation->id;
        }

        $sender = $type === 'campaign' ? SenderType::Campaign : ($agent ? SenderType::Agent : SenderType::System);
        $message = $this->sender->queue($channel, $phone, (string) $data['text'], $sender, $attributes, $key);

        if ($message->wasRecentlyCreated && isset($attributes['conversation_id'])) {
            ConversationEntry::create([
                'conversation_id' => $conversation->id,
                'message_id' => $message->id,
                'type' => 'message',
                'sender_type' => $sender,
                'agent_name' => $agent?->name,
                'body' => $message->body,
            ]);
            $conversation->forceFill(['last_message_at' => now(), 'last_message_preview' => Str::limit($message->body, 120)])->save();
        }

        return $message;
    }

    /** Vincula el número con el id del contacto en el sistema de la empresa (y sus conversaciones sin vincular). */
    public function linkContact(Channel $channel, string $phone, string $contactRef, ?string $name = null): Contact
    {
        $contact = Contact::firstOrNew(['tenant_id' => $channel->tenant_id, 'phone' => $phone]);
        $contact->fill(['contact_ref' => $contactRef, 'name' => $name ?? $contact->name])->save();

        Conversation::whereIn('channel_id', Channel::where('tenant_id', $channel->tenant_id)->select('id'))
            ->where('phone', $phone)->whereNull('contact_ref')
            ->update(['contact_ref' => $contactRef]);

        return $contact;
    }

    /**
     * @param  array<string, mixed>|null  $template
     * @return array{name: string, language: string, parameters: list<string>}|null
     */
    private function template(?array $template): ?array
    {
        if (empty($template['name'])) {
            return null;
        }

        return [
            'name' => (string) $template['name'],
            'language' => (string) ($template['language'] ?? 'es'),
            'parameters' => array_map('strval', array_values((array) ($template['parameters'] ?? []))),
        ];
    }
}
