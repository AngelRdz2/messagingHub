<?php

namespace App\Models;

use App\Enums\ChatbotState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Estado del bot en una conversación. contact_ref = contacto verificado (lo asigna el motor, nunca el contacto). */
#[Fillable([
    'conversation_id', 'contact_ref', 'state', 'pending_intent', 'context', 'failed_attempts', 'verified_at',
    'verification_expires_at', 'locked_until', 'last_interaction_at',
])]
class ChatbotSession extends Model
{
    protected function casts(): array
    {
        return [
            'state' => ChatbotState::class,
            'context' => 'array',
            'failed_attempts' => 'integer',
            'verified_at' => 'datetime',
            'verification_expires_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_interaction_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function isVerified(): bool
    {
        return $this->contact_ref !== null
            && $this->verified_at !== null
            && $this->verification_expires_at?->isFuture();
    }

    public function isLocked(): bool
    {
        return $this->locked_until?->isFuture() ?? false;
    }
}
