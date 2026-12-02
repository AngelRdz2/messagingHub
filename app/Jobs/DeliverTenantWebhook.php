<?php

namespace App\Jobs;

use App\Models\Tenant;
use App\Support\Signature;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Entrega un evento al webhook de una empresa. Si su sistema no responde 2xx se reintenta con espera creciente.
 */
class DeliverTenantWebhook implements ShouldQueue
{
    use Queueable;

    public int $timeout = 30;

    /** @param array{id: string, event: string, created_at: string, data: array<string, mixed>} $payload */
    public function __construct(public int $tenantId, public array $payload) {}

    public function tries(): int
    {
        return max(1, (int) config('hub.webhooks.tries', 6));
    }

    /** @return list<int> segundos entre intentos */
    public function backoff(): array
    {
        return [10, 60, 300, 900, 3600];
    }

    public function handle(): void
    {
        $tenant = Tenant::find($this->tenantId);
        if (! $tenant?->is_active || ! $tenant->webhook_url) {
            return;
        }

        $body = (string) json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $response = Http::timeout((int) config('hub.webhooks.timeout', 10))
            ->withHeaders(['X-Hub-Event' => $this->payload['event'], 'X-Hub-Delivery' => $this->payload['id']] + Signature::headers($body, (string) $tenant->webhook_secret))
            ->withBody($body, 'application/json')
            ->post($tenant->webhook_url);

        if (! $response->successful()) {
            throw new RuntimeException("El webhook de {$tenant->slug} respondió {$response->status()} al evento {$this->payload['event']}.");
        }
    }
}
