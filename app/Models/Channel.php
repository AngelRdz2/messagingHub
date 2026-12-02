<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Número de WhatsApp de una empresa: proveedor (simulator | meta | twilio), credenciales cifradas y rol del bot.
 * Su "key" pública identifica el canal en la URL del webhook del proveedor.
 */
#[Fillable(['tenant_id', 'bot_role_id', 'key', 'name', 'provider', 'phone_number', 'credentials', 'rate_limit_per_minute', 'is_active'])]
#[Hidden(['credentials'])]
class Channel extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Channel $channel) {
            $channel->key ??= 'ch_'.Str::lower((string) Str::ulid());
        });
    }

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'rate_limit_per_minute' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'key';
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function botRole(): BelongsTo
    {
        return $this->belongsTo(BotRole::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function credential(string $key, mixed $default = null): mixed
    {
        return ($this->credentials ?? [])[$key] ?? $default;
    }

    public function isSimulated(): bool
    {
        return $this->provider === 'simulator';
    }

    /** Textos y opciones del bot: del rol asignado o, sin rol, de la empresa. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->botRole ? $this->botRole->setting($key, $default) : $this->tenant->setting($key, $default);
    }

    /** URL que se registra en Meta/Twilio para este número. */
    public function webhookUrl(): string
    {
        $base = rtrim((string) config('hub.public_url'), '/');

        return $base !== '' ? $base.'/api/webhooks/whatsapp/'.$this->key : route('webhooks.whatsapp', $this);
    }
}
