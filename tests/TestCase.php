<?php

namespace Tests;

use App\Bot\RolePresets;
use App\Models\BotRole;
use App\Models\Channel;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected const WEBHOOK_URL = 'https://crm.test/hub/webhook';

    protected const TOOLS_URL = 'https://crm.test/hub/tools';

    protected string $apiKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        // Ninguna prueba debe salir a Internet: cada una simula (Http::fake) lo que llama.
        Http::preventStrayRequests();
    }

    protected function makeTenant(string $name = 'CRM Cobranza', ?string $webhookUrl = self::WEBHOOK_URL): Tenant
    {
        $tenant = new Tenant([
            'name' => $name,
            'slug' => str($name)->slug()->toString(),
            'webhook_url' => $webhookUrl,
            'webhook_secret' => 'whsec_test_'.$name,
            'settings' => ['company.name' => 'Almacenes Prueba'],
        ]);
        $this->apiKey = $tenant->issueApiKey();
        $tenant->save();

        return $tenant;
    }

    /** @param array<string, mixed> $credentials */
    protected function makeChannel(Tenant $tenant, string $provider = 'simulator', array $credentials = []): Channel
    {
        return Channel::create([
            'tenant_id' => $tenant->id,
            'name' => 'Canal '.$provider,
            'provider' => $provider,
            'phone_number' => '+14155238886',
            'credentials' => $credentials,
        ]);
    }

    protected function makeRole(Channel $channel, string $preset = 'cobranza', ?string $toolsUrl = self::TOOLS_URL): BotRole
    {
        $role = BotRole::create(['tenant_id' => $channel->tenant_id, 'name' => ucfirst($preset), 'driver' => 'remote', 'tools_url' => $toolsUrl]);
        RolePresets::apply($role, $preset);
        $channel->update(['bot_role_id' => $role->id]);

        return $role;
    }

    /** @return array<string, string> */
    protected function auth(?string $key = null): array
    {
        return ['Authorization' => 'Bearer '.($key ?? $this->apiKey), 'Accept' => 'application/json'];
    }
}
