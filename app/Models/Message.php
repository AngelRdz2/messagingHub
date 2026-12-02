<?php

namespace App\Models;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\SenderType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cada mensaje de WhatsApp enviado o recibido por un canal.
 * "metadata" son datos del sistema que lo envió (customer_ref, campaign_ref…) y se devuelven en los webhooks.
 */
#[Fillable([
    'channel_id', 'conversation_id', 'direction', 'sender_type', 'agent_ref', 'agent_name', 'phone', 'body', 'template',
    'provider', 'provider_message_id', 'idempotency_key', 'status', 'error_code', 'error_message', 'attempts', 'sent_at',
    'delivered_at', 'read_at', 'failed_at', 'metadata', 'meta',
])]
class Message extends Model
{
    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'status' => MessageStatus::class,
            'sender_type' => SenderType::class,
            'template' => 'array',
            'metadata' => 'array',
            'meta' => 'array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /** Representación pública (API y webhooks). */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'channel' => $this->channel?->key,
            'conversation_id' => $this->conversation_id,
            'direction' => $this->direction->value,
            'sender_type' => $this->sender_type->value,
            'agent' => $this->agent_name ? ['ref' => $this->agent_ref, 'name' => $this->agent_name] : null,
            'phone' => $this->phone,
            'body' => $this->body,
            'status' => $this->status->value,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'idempotency_key' => $this->idempotency_key,
            'metadata' => $this->metadata,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'read_at' => $this->read_at?->toIso8601String(),
            'failed_at' => $this->failed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
