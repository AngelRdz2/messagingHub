<?php

namespace App\Messaging;

use App\Jobs\DeliverTenantWebhook;
use App\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Eventos que el hub avisa al sistema de cada empresa (POST a tenants.webhook_url, firmado con webhook_secret):
 *  - message.received                 llegó un mensaje de un contacto
 *  - message.sent                     el hub respondió en una conversación (bot, avisos del sistema)
 *  - message.status                   cambió el estado de un mensaje enviado por la API (sent, delivered, read, failed)
 *  - contact.opted_out                el contacto pidió la baja de mensajes masivos
 *  - conversation.handoff_requested   el contacto pidió hablar con un asesor
 */
class TenantWebhooks
{
    /** @param array<string, mixed> $data */
    public function dispatch(Tenant $tenant, string $event, array $data): void
    {
        if (! $tenant->webhook_url) {
            return;
        }

        DeliverTenantWebhook::dispatch($tenant->id, [
            'id' => (string) Str::uuid(),
            'event' => $event,
            'created_at' => now()->toIso8601String(),
            'data' => $data,
        ])->onQueue('webhooks');
    }
}
