<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Channels\Form as ChannelForm;
use App\Livewire\Tenants\Index as Tenants;
use App\Models\Channel;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Panel del hub: números de WhatsApp con sus credenciales y empresas con sus llaves.
 */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['email' => 'admin@hub.test', 'password' => 'clave-segura-123']);
    }

    public function test_panel_requires_login(): void
    {
        $this->get('/numeros')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Messaging Hub');

        $this->admin();
        Livewire::test(Login::class)->set('email', 'admin@hub.test')->set('password', 'incorrecta')->call('login')->assertHasErrors('email');
        Livewire::test(Login::class)->set('email', 'admin@hub.test')->set('password', 'clave-segura-123')->call('login')->assertRedirect(route('channels.index'));
        $this->assertAuthenticated();
    }

    public function test_pages_render_for_admin(): void
    {
        $channel = $this->makeChannel($this->makeTenant());
        $this->actingAs($this->admin());

        $this->get('/numeros')->assertOk()->assertSee($channel->name);
        $this->get('/numeros/nuevo')->assertOk()->assertSee('Nuevo número de WhatsApp');
        $this->get('/numeros/'.$channel->key)->assertOk()->assertSee($channel->key);
        $this->get('/empresas')->assertOk()->assertSee('CRM Cobranza');
    }

    public function test_meta_number_is_saved_with_encrypted_credentials(): void
    {
        $tenant = $this->makeTenant();
        $role = $this->makeRole($this->makeChannel($tenant), 'cobranza');
        $this->actingAs($this->admin());

        // Los secretos son obligatorios en un número nuevo
        Livewire::test(ChannelForm::class)
            ->set('tenantId', (string) $tenant->id)->set('name', 'WhatsApp cobranza')->set('provider', 'meta')
            ->call('save')
            ->assertHasErrors(['fields.phone_number_id', 'secrets.access_token', 'secrets.app_secret', 'secrets.verify_token']);

        Livewire::test(ChannelForm::class)
            ->set('tenantId', (string) $tenant->id)->set('name', 'WhatsApp cobranza')->set('provider', 'meta')
            ->set('phoneNumber', '7012-3456')->set('botRoleId', (string) $role->id)
            ->set('fields.phone_number_id', '78014460')
            ->set('secrets.access_token', 'EAAG-token-secreto')->set('secrets.app_secret', 'app-secret')->set('secrets.verify_token', 'verify-me')
            ->call('save')
            ->assertHasNoErrors();

        $channel = Channel::where('name', 'WhatsApp cobranza')->firstOrFail();
        $this->assertSame('meta', $channel->provider);
        $this->assertSame('+50370123456', $channel->phone_number);
        $this->assertSame($role->id, $channel->bot_role_id);
        $this->assertSame('EAAG-token-secreto', $channel->credential('access_token'));
        $this->assertStringNotContainsString('EAAG-token-secreto', (string) DB::table('channels')->where('id', $channel->id)->value('credentials'), 'Guardado cifrado');

        // Editar sin escribir los secretos los conserva; el formulario no los muestra
        Livewire::test(ChannelForm::class, ['channel' => $channel])
            ->assertSet('secrets.access_token', '')
            ->assertDontSee('EAAG-token-secreto')
            ->set('fields.phone_number_id', '99999999')
            ->call('save')
            ->assertHasNoErrors();
        $channel->refresh();
        $this->assertSame('99999999', $channel->credential('phone_number_id'));
        $this->assertSame('EAAG-token-secreto', $channel->credential('access_token'));
    }

    public function test_switching_to_twilio_asks_for_its_credentials(): void
    {
        $channel = $this->makeChannel($this->makeTenant(), 'meta', ['phone_number_id' => '1', 'access_token' => 'x', 'app_secret' => 'y', 'verify_token' => 'z']);
        $this->actingAs($this->admin());

        Livewire::test(ChannelForm::class, ['channel' => $channel])
            ->set('provider', 'twilio')->set('phoneNumber', '')
            ->call('save')
            ->assertHasErrors(['fields.account_sid', 'secrets.auth_token', 'phoneNumber'])
            ->set('phoneNumber', '+1 415 523 8886')->set('fields.account_sid', 'AC123')->set('secrets.auth_token', 'tw-token')
            ->call('save')
            ->assertHasNoErrors();

        $channel->refresh();
        $this->assertSame('twilio', $channel->provider);
        $this->assertSame(['account_sid' => 'AC123', 'auth_token' => 'tw-token'], $channel->credentials, 'No quedan credenciales del proveedor anterior');
    }

    public function test_send_test_message_from_panel(): void
    {
        $channel = $this->makeChannel($this->makeTenant());
        $this->actingAs($this->admin());

        Livewire::test(ChannelForm::class, ['channel' => $channel])
            ->set('testNumber', '7012-3456')->call('sendTest')
            ->assertSet('testResult.ok', true);
    }

    public function test_tenant_key_is_shown_once_and_can_be_rotated(): void
    {
        $this->actingAs($this->admin());

        $component = Livewire::test(Tenants::class)
            ->call('create')
            ->set('name', 'Taller Automotriz')->set('companyName', 'Autos XYZ')->set('webhookUrl', 'https://taller.test/hub/webhook')
            ->call('save')
            ->assertHasNoErrors();

        $key = $component->get('issued.key');
        $this->assertStringStartsWith('hub_', $key);
        $tenant = Tenant::where('slug', 'taller-automotriz')->firstOrFail();
        $this->assertSame('Autos XYZ', $tenant->setting('company.name'));
        $this->assertSame($tenant->webhook_secret, $component->get('issued.secret'));
        $this->getJson('/api/v1/channels', $this->auth($key))->assertOk();

        // Nombre repetido
        Livewire::test(Tenants::class)->call('create')->set('name', 'Taller automotriz')->call('save')->assertHasErrors('name');

        $newKey = Livewire::test(Tenants::class)->call('rotateKey', $tenant->id)->get('issued.key');
        $this->assertNotSame($key, $newKey);
        $this->getJson('/api/v1/channels', $this->auth($key))->assertUnauthorized();
        $this->getJson('/api/v1/channels', $this->auth($newKey))->assertOk();
    }
}
