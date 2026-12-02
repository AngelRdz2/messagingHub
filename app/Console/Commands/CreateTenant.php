<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Crea una empresa (sistema que usa el hub) y muestra UNA sola vez su llave de API y su secreto de webhooks.
 *   php artisan hub:tenant "CRM Cobranza" --webhook-url=https://crm.ejemplo.com/hub/webhook --company="Mi empresa"
 *   php artisan hub:tenant crm-cobranza --rotate-key   (genera una llave nueva; la anterior deja de funcionar)
 */
class CreateTenant extends Command
{
    protected $signature = 'hub:tenant {name : Nombre o slug de la empresa}
        {--webhook-url= : URL donde el sistema recibe los eventos del hub}
        {--company= : Nombre comercial que se muestra en los mensajes ({{empresa}})}
        {--rotate-key : Genera una llave nueva para una empresa existente}';

    protected $description = 'Crea una empresa del hub o renueva su llave de API';

    public function handle(): int
    {
        $name = (string) $this->argument('name');
        $tenant = Tenant::where('slug', Str::slug($name))->orWhere('slug', $name)->first();

        if ($tenant && ! $this->option('rotate-key')) {
            $this->error("La empresa {$tenant->slug} ya existe. Usa --rotate-key para generarle una llave nueva.");

            return self::FAILURE;
        }

        if (! $tenant) {
            $tenant = new Tenant([
                'name' => $name,
                'slug' => Str::slug($name),
                'webhook_url' => $this->option('webhook-url'),
                'webhook_secret' => 'whsec_'.Str::random(40),
                'settings' => array_filter(['company.name' => $this->option('company') ?: $name]),
            ]);
        } elseif ($this->option('webhook-url')) {
            $tenant->webhook_url = $this->option('webhook-url');
        }

        $key = $tenant->issueApiKey();
        $tenant->save();

        $this->info("Empresa: {$tenant->name} ({$tenant->slug})");
        $this->newLine();
        $this->warn('Guarda estos valores ahora: no se vuelven a mostrar.');
        $this->line("  Llave de API (Authorization: Bearer):  {$key}");
        $this->line("  Secreto de webhooks y herramientas:     {$tenant->webhook_secret}");

        return self::SUCCESS;
    }
}
