<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Sistema o empresa que usa el hub (el CRM de cobranza, un sistema automotriz…).
 * Se autentica con su llave de API y recibe los eventos en su webhook_url, firmados con webhook_secret.
 */
#[Fillable(['name', 'slug', 'webhook_url', 'webhook_secret', 'settings', 'is_active'])]
#[Hidden(['api_key_hash', 'webhook_secret'])]
class Tenant extends Model
{
    protected function casts(): array
    {
        return [
            'webhook_secret' => 'encrypted',
            'settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    public function botRoles(): HasMany
    {
        return $this->hasMany(BotRole::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** Configuración de la empresa con respaldo en config('hub.defaults'). Las claves llevan punto: "company.name". */
    public function setting(string $key, mixed $default = null): mixed
    {
        $settings = $this->settings ?? [];

        return array_key_exists($key, $settings) ? $settings[$key] : (config('hub.defaults')[$key] ?? $default);
    }

    /** Genera una llave de API nueva; devuelve la llave en claro (solo se puede mostrar en este momento). */
    public function issueApiKey(): string
    {
        $key = 'hub_'.Str::random(40);
        $this->forceFill(['api_key_hash' => hash('sha256', $key), 'api_key_prefix' => substr($key, 0, 12)]);

        return $key;
    }

    public static function findByApiKey(string $key): ?self
    {
        return $key === '' ? null : self::where('api_key_hash', hash('sha256', $key))->where('is_active', true)->first();
    }
}
