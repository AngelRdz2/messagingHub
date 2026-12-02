<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Enums\SenderType;
use App\Jobs\SendMessageJob;
use App\Messaging\MessageSender;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MessagesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_requires_a_valid_key(): void
    {
        $this->makeTenant();

        $this->getJson('/api/v1/channels')->assertUnauthorized();
        $this->getJson('/api/v1/channels', $this->auth('hub_invalida'))->assertUnauthorized();
        $this->getJson('/api/v1/channels', $this->auth())->assertOk()->assertJsonPath('data', []);
    }

    public function test_send_message_and_notify_status_with_signed_webhook(): void
    {
        Http::fake([self::WEBHOOK_URL => Http::response(['ok' => true])]);
        $tenant = $this->makeTenant();
        $channel = $this->makeChannel($tenant);

        $response = $this->postJson('/api/v1/messages', [
            'to' => '7012-3456',
            'text' => 'Hola María, su cuota vence mañana.',
            'idempotency_key' => 'cobro-151-2026-12',
            'metadata' => ['customer_ref' => '151', 'campaign_ref' => 'nov'],
        ], $this->auth());

        $response->assertStatus(202)
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.phone', '50370123456')
            ->assertJsonPath('data.channel', $channel->key)
            ->assertJsonPath('data.metadata.customer_ref', '151');

        // El sistema recibe el estado firmado con su secreto
        Http::assertSent(function (HttpRequest $request) use ($tenant) {
            return $request->url() === self::WEBHOOK_URL
                && $request['event'] === 'message.status'
                && $request['data']['message']['status'] === 'delivered'
                && $request['data']['message']['metadata']['campaign_ref'] === 'nov'
                && Signature::verify($request->body(), $tenant->webhook_secret, (int) $request->header('X-Hub-Timestamp')[0], $request->header('X-Hub-Signature')[0]);
        });

        // Repetir la petición no envía otro mensaje
        $this->postJson('/api/v1/messages', ['to' => '7012-3456', 'text' => 'Hola María, su cuota vence mañana.', 'idempotency_key' => 'cobro-151-2026-12'], $this->auth())
            ->assertOk()->assertJsonPath('data.id', $response->json('data.id'));
        $this->assertSame(1, Message::count());

        $this->getJson('/api/v1/messages/'.$response->json('data.id'), $this->auth())->assertOk()->assertJsonPath('data.status', 'delivered');
    }

    public function test_tenants_cannot_see_each_other(): void
    {
        Http::fake([self::WEBHOOK_URL => Http::response(['ok' => true])]);
        $other = $this->makeTenant('Taller Automotriz');
        $otherKey = $this->apiKey;
        $otherChannel = $this->makeChannel($other);

        $this->makeChannel($this->makeTenant()); // $this->apiKey es ahora la de esta empresa

        $this->postJson('/api/v1/messages', ['channel' => $otherChannel->key, 'to' => '70123456', 'text' => 'Hola'], $this->auth())
            ->assertNotFound()->assertJsonPath('code', 'channel_not_found');

        $message = $this->postJson('/api/v1/messages', ['to' => '70123456', 'text' => 'Hola'], $this->auth($otherKey))->assertStatus(202);
        $this->getJson('/api/v1/messages/'.$message->json('data.id'), $this->auth())->assertNotFound();
    }

    public function test_outside_service_window_requires_approved_template(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.T1']]]),
            self::WEBHOOK_URL => Http::response(['ok' => true]),
        ]);
        $tenant = $this->makeTenant();
        $this->makeChannel($tenant, 'meta', ['phone_number_id' => '123', 'access_token' => 'tok', 'app_secret' => 'sec', 'verify_token' => 'ver']);

        $this->postJson('/api/v1/messages', ['to' => '70123456', 'text' => 'Hola'], $this->auth())
            ->assertStatus(422)->assertJsonPath('code', 'outside_service_window');

        $this->postJson('/api/v1/messages', [
            'to' => '70123456',
            'text' => 'Hola María, su saldo es $430.00',
            'template' => ['name' => 'cobranza_urgente', 'language' => 'es', 'parameters' => ['María', '430.00']],
        ], $this->auth())->assertStatus(202)->assertJsonPath('data.status', 'sent');

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com')
            && $r['type'] === 'template'
            && $r['template']['name'] === 'cobranza_urgente'
            && $r['template']['components'][0]['parameters'][1]['text'] === '430.00');
    }

    public function test_campaign_messages_respect_opt_out_and_batch_reports_each_item(): void
    {
        Http::fake([self::WEBHOOK_URL => Http::response(['ok' => true])]);
        $tenant = $this->makeTenant();
        $this->makeChannel($tenant);
        Contact::create(['tenant_id' => $tenant->id, 'phone' => '50370000001', 'opted_out_at' => now()]);

        $response = $this->postJson('/api/v1/messages/batch', ['messages' => [
            ['to' => '70000001', 'text' => 'Promo', 'type' => 'campaign'],
            ['to' => '70000002', 'text' => 'Promo', 'type' => 'campaign', 'idempotency_key' => 'promo-2'],
            ['to' => '70000003'],
        ]], $this->auth())->assertOk();

        $response->assertJsonPath('accepted', 1)->assertJsonPath('rejected', 2)
            ->assertJsonPath('data.0.error.code', 'opted_out')
            ->assertJsonPath('data.1.data.status', 'delivered')
            ->assertJsonPath('data.2.error.code', 'validation_failed');
    }

    public function test_direct_message_is_recorded_in_conversation_and_links_contact(): void
    {
        Http::fake([self::WEBHOOK_URL => Http::response(['ok' => true])]);
        $tenant = $this->makeTenant();
        $channel = $this->makeChannel($tenant);

        $this->postJson('/api/v1/messages', [
            'to' => '70123456', 'text' => 'Hola, le escribe Carlos de cobros.', 'record_in_conversation' => true,
            'contact_ref' => '151', 'contact_name' => 'María López', 'agent' => ['ref' => '7', 'name' => 'Carlos'],
        ], $this->auth())->assertStatus(202)->assertJsonPath('data.sender_type', 'agent');

        $conversation = Conversation::where('channel_id', $channel->id)->firstOrFail();
        $this->assertSame('151', $conversation->contact_ref);
        $this->assertSame('Carlos', $conversation->assigned_agent_name);
        $this->assertTrue($conversation->entries()->where('body', 'Hola, le escribe Carlos de cobros.')->exists());

        $this->getJson('/api/v1/contacts/70123456', $this->auth())->assertOk()->assertJsonPath('data.contact_ref', '151');
        $this->getJson('/api/v1/conversations?contact_ref=151', $this->auth())->assertOk()->assertJsonPath('data.0.id', $conversation->id);
    }

    public function test_message_accepted_by_twilio_is_not_retried(): void
    {
        Http::fake([
            'api.twilio.com/*' => Http::response(['sid' => 'SM123', 'status' => 'queued'], 201),
            self::WEBHOOK_URL => Http::response(['ok' => true]),
        ]);
        $tenant = $this->makeTenant();
        $channel = $this->makeChannel($tenant, 'twilio', ['account_sid' => 'AC1', 'auth_token' => 'tw', 'from_number' => '+14155238886']);
        $message = app(MessageSender::class)->create($channel, '70123456', 'Hola', SenderType::System);

        $job = (new SendMessageJob($message->id, $channel->id))->withFakeQueueInteractions();
        $job->handle(app(MessageSender::class));

        $job->assertNotReleased();
        $this->assertSame(MessageStatus::Queued, $message->fresh()->status);
        $this->assertSame('SM123', $message->fresh()->provider_message_id);
    }
}
