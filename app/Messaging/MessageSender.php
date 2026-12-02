<?php

namespace App\Messaging;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\SenderType;
use App\Jobs\SendMessageJob;
use App\Messaging\Data\Agent;
use App\Models\Channel;
use App\Models\Conversation;
use App\Models\ConversationEntry;
use App\Models\Message;
use App\Support\Phone;
use App\WhatsApp\Contracts\WhatsAppProvider;
use App\WhatsApp\Data\SendResult;
use App\WhatsApp\WhatsAppManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Punto único de salida de mensajes. Registra cada mensaje, evita duplicados con la clave de idempotencia
 * (por canal) y lo entrega con el proveedor del canal.
 */
class MessageSender
{
    public function __construct(
        private WhatsAppManager $whatsapp,
        private TenantWebhooks $webhooks,
    ) {}

    /**
     * Crea el mensaje y lo encola. Si ya existe uno con la misma clave de idempotencia en el canal, lo devuelve sin duplicarlo.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function queue(Channel $channel, string $phone, string $body, SenderType $sender, array $attributes = [], ?string $idempotencyKey = null): Message
    {
        $message = $this->create($channel, $phone, $body, $sender, $attributes, $idempotencyKey);

        if ($message->wasRecentlyCreated) {
            $this->enqueue($message);
        }

        return $message;
    }

    public function enqueue(Message $message): void
    {
        $message->loadMissing('channel');
        $message->update(['status' => MessageStatus::Queued]);
        SendMessageJob::dispatch($message->id, $message->channel_id, $message->channel->rate_limit_per_minute)->onQueue('whatsapp');
    }

    /**
     * Envío inmediato dentro de una conversación (respuestas del bot y de asesores). Queda en la línea de tiempo.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function replyInConversation(Conversation $conversation, string $body, SenderType $sender, ?Agent $agent = null, array $attributes = []): Message
    {
        $conversation->loadMissing('channel');
        $message = $this->create($conversation->channel, $conversation->phone, $body, $sender, array_merge([
            'conversation_id' => $conversation->id,
            'agent_ref' => $agent?->ref,
            'agent_name' => $agent?->name,
        ], $attributes));

        ConversationEntry::create([
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'type' => 'message',
            'sender_type' => $sender,
            'agent_name' => $agent?->name,
            'body' => $body,
        ]);

        $conversation->forceFill([
            'last_message_at' => now(),
            'last_message_preview' => Str::limit($body, 120),
        ])->save();

        $message = $this->deliver($message);

        // Respuestas que el hub genera (bot, avisos, asesor desde el hub): el sistema las recibe para su copia de la conversación.
        if (! ($message->meta['via_api'] ?? false)) {
            $conversation->loadMissing('channel.tenant');
            $this->webhooks->dispatch($conversation->channel->tenant, 'message.sent', [
                'message' => $message->setRelation('channel', $conversation->channel)->toPayload(),
                'conversation' => $conversation->toPayload(),
            ]);
        }

        return $message;
    }

    /** @param array<string, mixed> $attributes */
    public function create(Channel $channel, string $phone, string $body, SenderType $sender, array $attributes = [], ?string $idempotencyKey = null): Message
    {
        $data = array_merge([
            'channel_id' => $channel->id,
            'direction' => MessageDirection::Outbound,
            'sender_type' => $sender,
            'phone' => Phone::normalize($phone) ?? $phone,
            'body' => $body,
            'provider' => $channel->provider,
            'status' => MessageStatus::Pending,
            'idempotency_key' => $idempotencyKey,
        ], $attributes);

        if ($idempotencyKey === null) {
            return Message::create($data);
        }

        try {
            return Message::firstOrCreate(['channel_id' => $channel->id, 'idempotency_key' => $idempotencyKey], $data);
        } catch (UniqueConstraintViolationException) {
            return Message::where('channel_id', $channel->id)->where('idempotency_key', $idempotencyKey)->firstOrFail();
        }
    }

    /**
     * Entrega el mensaje al proveedor. Seguro ante reintentos: un mensaje ya enviado no se vuelve a enviar.
     */
    public function deliver(Message $message): Message
    {
        $lock = Cache::lock('hub:message:'.$message->id, 60);
        if (! $lock->get()) {
            return $message;
        }

        try {
            $message->refresh();
            if (! in_array($message->status, [MessageStatus::Pending, MessageStatus::Queued], true) || $message->provider_message_id) {
                return $message;
            }

            $message->loadMissing('channel');
            $provider = $this->whatsapp->for($message->channel);
            $message->increment('attempts');

            try {
                $result = $this->dispatchToProvider($message, $provider);
            } catch (Throwable $e) {
                report($e);
                $result = SendResult::failed('EXCEPTION', Str::limit($e->getMessage(), 450), retryable: true);
            }

            $this->applyResult($message, $result);

            return $message;
        } finally {
            $lock->release();
        }
    }

    public function applyResult(Message $message, SendResult $result): void
    {
        if ($result->success) {
            $message->forceFill([
                'status' => $result->status,
                'provider_message_id' => $result->providerMessageId,
                'sent_at' => now(),
                'delivered_at' => in_array($result->status, [MessageStatus::Delivered, MessageStatus::Read], true) ? now() : null,
                'error_code' => null,
                'error_message' => null,
            ])->save();

            return;
        }

        $message->forceFill([
            'status' => $result->retryable ? $message->status : MessageStatus::Failed,
            'error_code' => $result->errorCode,
            'error_message' => Str::limit((string) $result->errorMessage, 490),
            'failed_at' => $result->retryable ? null : now(),
            'meta' => array_merge($message->meta ?? [], ['retryable' => $result->retryable]),
        ])->save();
    }

    public function markFailed(Message $message, string $reason): void
    {
        $message->forceFill([
            'status' => MessageStatus::Failed,
            'failed_at' => now(),
            'error_message' => $message->error_message ?? $reason,
        ])->save();
    }

    /** Avisa el estado al sistema que envió el mensaje por la API (los mensajes del bot no se avisan). */
    public function notifyStatus(Message $message): void
    {
        if (! ($message->meta['via_api'] ?? false)) {
            return;
        }

        $message->loadMissing('channel.tenant');
        $this->webhooks->dispatch($message->channel->tenant, 'message.status', ['message' => $message->toPayload()]);
    }

    /**
     * Fuera de la ventana de 24 h, WhatsApp solo permite plantillas aprobadas: si el mensaje trae una plantilla
     * (nombre en Meta o Content SID en Twilio) se envía como plantilla con sus parámetros.
     */
    private function dispatchToProvider(Message $message, WhatsAppProvider $provider): SendResult
    {
        $template = $message->template;

        if ($template && ! empty($template['name']) && ! $provider->isSimulation() && ! $this->insideServiceWindow($message)) {
            return $provider->sendTemplate($message->phone, (string) $template['name'], (string) ($template['language'] ?? 'es'), array_values((array) ($template['parameters'] ?? [])), $message->body);
        }

        return $provider->sendText($message->phone, $message->body);
    }

    private function insideServiceWindow(Message $message): bool
    {
        $conversation = $message->conversation_id
            ? $message->conversation()->first()
            : Conversation::where('channel_id', $message->channel_id)->where('phone', $message->phone)->first();

        return $conversation?->withinServiceWindow() ?? false;
    }
}
