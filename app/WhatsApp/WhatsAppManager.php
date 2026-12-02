<?php

namespace App\WhatsApp;

use App\Models\Channel;
use App\WhatsApp\Contracts\WhatsAppProvider;
use App\WhatsApp\Providers\MetaCloudProvider;
use App\WhatsApp\Providers\SimulatorProvider;
use App\WhatsApp\Providers\TwilioProvider;
use InvalidArgumentException;

/**
 * Crea el proveedor de WhatsApp de un canal, con las credenciales de ese número.
 */
class WhatsAppManager
{
    public const PROVIDERS = [
        'simulator' => SimulatorProvider::class,
        'meta' => MetaCloudProvider::class,
        'twilio' => TwilioProvider::class,
    ];

    public function for(Channel $channel): WhatsAppProvider
    {
        $class = self::PROVIDERS[$channel->provider] ?? throw new InvalidArgumentException("Proveedor de WhatsApp desconocido: {$channel->provider}");

        return new $class($channel);
    }
}
