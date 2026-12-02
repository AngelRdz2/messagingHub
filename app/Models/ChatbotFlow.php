<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Intención del bot de un rol: palabras clave, respuesta fija (opcional) y prioridad. */
#[Fillable(['bot_role_id', 'intent', 'name', 'keywords', 'response', 'requires_verification', 'priority', 'is_active'])]
class ChatbotFlow extends Model
{
    protected function casts(): array
    {
        return ['keywords' => 'array', 'requires_verification' => 'boolean', 'is_active' => 'boolean', 'priority' => 'integer'];
    }

    public function botRole(): BelongsTo
    {
        return $this->belongsTo(BotRole::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
