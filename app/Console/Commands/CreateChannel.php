<?php

namespace App\Console\Commands;

use App\Models\Channel;
use App\Models\Tenant;
use App\WhatsApp\WhatsAppManager;
use Illuminate\Console\Command;

/**
 * Registra un número de WhatsApp (canal) para una empresa. Las credenciales se piden en pantalla (no quedan en el historial).
 *   php artisan hub:channel crm-cobranza --provider=simulator --name="Pruebas"
 *   php artisan hub:channel crm-cobranza --provider=twilio --name="WhatsApp cobranza" --phone=+14155238886
 */
class CreateChannel extends Command
{
    protected $signature = 'hub:channel {tenant : Slug de la empresa}
        {--provider=simulator : simulator | meta | twilio}
        {--name= : Nombre del canal}
        {--phone= : Número de WhatsApp del canal}
        {--rate=60 : Mensajes por minuto}';

    protected $description = 'Registra un número de WhatsApp (canal) para una empresa';

    private const CREDENTIALS = [
        'simulator' => [],
        'meta' => ['phone_number_id' => false, 'access_token' => true, 'app_secret' => true, 'verify_token' => true],
        'twilio' => ['account_sid' => false, 'auth_token' => true],
    ];

    public function handle(): int
    {
        $tenant = Tenant::where('slug', $this->argument('tenant'))->first();
        $provider = (string) $this->option('provider');

        if (! $tenant) {
            $this->error('Empresa no encontrada.');

            return self::FAILURE;
        }
        if (! isset(WhatsAppManager::PROVIDERS[$provider])) {
            $this->error('Proveedor inválido. Opciones: '.implode(', ', array_keys(WhatsAppManager::PROVIDERS)));

            return self::FAILURE;
        }

        $credentials = [];
        foreach (self::CREDENTIALS[$provider] as $field => $secret) {
            $credentials[$field] = $secret ? $this->secret($field) : $this->ask($field);
        }
        if ($provider === 'twilio') {
            $credentials['from_number'] = (string) $this->option('phone');
        }

        $channel = Channel::create([
            'tenant_id' => $tenant->id,
            'name' => $this->option('name') ?: $tenant->name.' · '.$provider,
            'provider' => $provider,
            'phone_number' => $this->option('phone'),
            'credentials' => $credentials,
            'rate_limit_per_minute' => max(1, (int) $this->option('rate')),
        ]);

        $this->info("Canal creado: {$channel->name}");
        $this->line("  Key del canal:  {$channel->key}");
        $this->line('  Webhook para Meta/Twilio:  '.$channel->webhookUrl());
        $this->line('  Asigna un rol del bot con: php artisan hub:role '.$tenant->slug.' "Nombre" --channel='.$channel->key);

        return self::SUCCESS;
    }
}
