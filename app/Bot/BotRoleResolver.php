<?php

namespace App\Bot;

use App\Bot\Contracts\BotRole;
use App\Bot\Roles\RemoteBotRole;
use App\Models\Channel;
use InvalidArgumentException;

/**
 * Devuelve el comportamiento del rol asignado a un canal (null si el canal no tiene bot).
 * Para agregar otro tipo de rol (p. ej. con IA) se agrega un "driver" aquí.
 */
class BotRoleResolver
{
    public function __construct(private ToolClient $tools) {}

    public function for(Channel $channel): ?BotRole
    {
        $role = $channel->botRole;
        if ($role === null) {
            return null;
        }

        return match ($role->driver) {
            'remote' => new RemoteBotRole($role, $this->tools),
            default => throw new InvalidArgumentException("Tipo de rol del bot desconocido: {$role->driver}"),
        };
    }
}
