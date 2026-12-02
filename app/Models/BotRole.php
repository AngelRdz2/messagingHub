<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rol del bot de una empresa ("Cobranza", "Taller automotriz"…). Se asigna a uno o más canales.
 * Define las intenciones (chatbot_flows), cuáles requieren identidad verificada y la URL de las herramientas
 * del sistema que responden las consultas.
 */
#[Fillable(['tenant_id', 'name', 'driver', 'tools_url', 'protected_intents', 'settings'])]
class BotRole extends Model
{
    protected function casts(): array
    {
        return ['protected_intents' => 'array', 'settings' => 'array'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function flows(): HasMany
    {
        return $this->hasMany(ChatbotFlow::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(Channel::class);
    }

    /** Configuración del rol; si no la define, la de la empresa; si no, el valor por defecto. */
    public function setting(string $key, mixed $default = null): mixed
    {
        $settings = $this->settings ?? [];

        return array_key_exists($key, $settings) ? $settings[$key] : $this->tenant->setting($key, $default);
    }
}
