<?php

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Messaging\MessageSender;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Throwable;

/**
 * Envía un mensaje respetando el límite por minuto de su canal. Reintenta errores temporales
 * (hasta 3 intentos con espera creciente) y avisa el resultado final al sistema que lo envió.
 */
class SendMessageJob implements ShouldQueue
{
    use Queueable;

    public const MAX_SEND_ATTEMPTS = 3;

    public int $tries = 0; // controlado por retryUntil (los bloqueos por límite de tasa no cuentan como fallos)

    public int $timeout = 60;

    public function __construct(public int $messageId, public int $channelId, public int $perMinute = 60) {}

    public function middleware(): array
    {
        return [new RateLimited('hub-outbound')];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(12);
    }

    public function handle(MessageSender $sender): void
    {
        $message = Message::find($this->messageId);
        if (! $message || ! in_array($message->status, [MessageStatus::Pending, MessageStatus::Queued], true)) {
            return;
        }

        $sender->deliver($message);
        $message->refresh();

        // Error temporal: reintentar con espera creciente. Si el proveedor ya aceptó el mensaje (tiene su id) no hay nada
        // que reintentar aunque siga "en cola" (así responde Twilio): el estado final llega por el webhook de estado.
        if (! $message->provider_message_id && in_array($message->status, [MessageStatus::Pending, MessageStatus::Queued], true)) {
            if ($message->attempts < self::MAX_SEND_ATTEMPTS) {
                $this->release([30, 120, 600][$message->attempts - 1] ?? 600);

                return;
            }
            $sender->markFailed($message, 'Se agotaron los reintentos de envío.');
        }

        $sender->notifyStatus($message);
    }

    public function failed(?Throwable $e): void
    {
        $message = Message::find($this->messageId);
        if ($message && ! $message->provider_message_id && in_array($message->status, [MessageStatus::Pending, MessageStatus::Queued], true)) {
            $sender = app(MessageSender::class);
            $sender->markFailed($message, 'Error al procesar el envío: '.$e?->getMessage());
            $sender->notifyStatus($message->fresh());
        }
    }
}
