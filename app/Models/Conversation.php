<?php

namespace App\Models;

use App\Enums\ConversationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'channel_id', 'phone', 'contact_ref', 'contact_name', 'status', 'assigned_agent_ref', 'assigned_agent_name', 'unread_count',
    'last_message_at', 'last_inbound_at', 'last_message_preview', 'agent_requested_at', 'closed_at',
])]
class Conversation extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'agent_requested_at' => 'datetime',
            'closed_at' => 'datetime',
            'unread_count' => 'integer',
        ];
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(ConversationEntry::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ConversationAssignment::class);
    }

    public function chatbotSession(): HasOne
    {
        return $this->hasOne(ChatbotSession::class);
    }

    public function isBotHandling(): bool
    {
        return $this->status === ConversationStatus::Bot;
    }

    /** Ventana de atención de 24 h de WhatsApp: fuera de ella solo se permiten plantillas aprobadas. */
    public function withinServiceWindow(): bool
    {
        return $this->last_inbound_at !== null && $this->last_inbound_at->gt(now()->subHours(24));
    }

    public function displayName(): string
    {
        return $this->contact_name ?? '+'.$this->phone;
    }

    /** Representación pública (API y webhooks). */
    public function toPayload(): array
    {
        $this->loadMissing('channel');

        return [
            'id' => $this->id,
            'channel' => $this->channel->key,
            'phone' => $this->phone,
            'contact_ref' => $this->contact_ref,
            'contact_name' => $this->contact_name,
            'status' => $this->status->value,
            'assigned_agent' => $this->assigned_agent_name ? ['ref' => $this->assigned_agent_ref, 'name' => $this->assigned_agent_name] : null,
            'unread_count' => $this->unread_count,
            'within_service_window' => $this->withinServiceWindow(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'last_message_preview' => $this->last_message_preview,
            'agent_requested_at' => $this->agent_requested_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
        ];
    }
}
