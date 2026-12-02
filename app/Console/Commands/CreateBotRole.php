<?php

namespace App\Console\Commands;

use App\Bot\RolePresets;
use App\Models\BotRole;
use App\Models\Tenant;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Crea (o actualiza) un rol del bot de una empresa y lo asigna a un canal.
 *   php artisan hub:role crm-cobranza "Cobranza" --preset=cobranza --tools-url=https://crm.ejemplo.com/hub/tools --channel=ch_...
 */
class CreateBotRole extends Command
{
    protected $signature = 'hub:role {tenant : Slug de la empresa}
        {name : Nombre del rol}
        {--preset=base : Intenciones iniciales (base, cobranza, automotriz)}
        {--tools-url= : URL base de las herramientas que expone el sistema}
        {--channel= : Key del canal al que se asigna el rol}';

    protected $description = 'Crea un rol del bot (intenciones + herramientas) y lo asigna a un canal';

    public function handle(): int
    {
        $tenant = Tenant::where('slug', $this->argument('tenant'))->first();
        if (! $tenant) {
            $this->error('Empresa no encontrada.');

            return self::FAILURE;
        }

        $role = BotRole::firstOrNew(['tenant_id' => $tenant->id, 'name' => (string) $this->argument('name')]);
        $role->driver = 'remote';
        if ($this->option('tools-url')) {
            $role->tools_url = (string) $this->option('tools-url');
        }
        $role->save();
        $role->setRelation('tenant', $tenant);

        try {
            RolePresets::apply($role, (string) $this->option('preset'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($key = $this->option('channel')) {
            $updated = $tenant->channels()->where('key', $key)->update(['bot_role_id' => $role->id]);
            $updated ? $this->line("  Asignado al canal {$key}") : $this->warn("  No se encontró el canal {$key} en esta empresa.");
        }

        $this->info("Rol \"{$role->name}\" listo: ".$role->flows()->count().' intenciones; protegidas: '.(implode(', ', $role->protected_intents ?? []) ?: 'ninguna'));
        if (! $role->tools_url) {
            $this->warn('  Sin --tools-url: las consultas protegidas responderán "no disponible" hasta configurarla.');
        }

        return self::SUCCESS;
    }
}
