<?php

namespace Tests\Feature;

use App\Enums\ConversationStatus;
use App\Enums\MessageStatus;
use App\Enums\SenderType;
use App\Models\Channel;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Support\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Mensajes entrantes por el webhook del proveedor y bot con un rol remoto (herramientas HTTP del sistema).
 */
class InboundAndBotTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '50370123456';

    private Channel $channel;

    /** false = las herramientas del sistema responden con error */
    private bool $toolsUp = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->channel = $this->makeChannel($this->makeTenant());
        $this->makeRole($this->channel, 'cobranza');
        $this->fakeCrm();
    }

    /** Simula el sistema de cobranza: su webhook y sus herramientas para el bot. */
    private function fakeCrm(): void
    {
        $tool = fn (array $json) => $this->toolsUp ? Http::response($json) : Http::response('Error', 500);

        Http::fake([
            self::WEBHOOK_URL => Http::response(['ok' => true]),
            self::TOOLS_URL.'/identity/begin' => fn (HttpRequest $r) => $tool(match (true) {
                $r['input'] === '01234567-8' && $r['conversation']['phone'] === self::PHONE => ['outcome' => 'verified', 'contact_ref' => '151', 'method_label' => 'número registrado'],
                $r['input'] === '01234567-8' => ['outcome' => 'failed', 'message' => 'Solo podemos mostrar información si escribes desde tu número registrado.'],
                default => ['outcome' => 'invalid', 'message' => 'El DUI debe tener 9 dígitos.'],
            }),
            self::TOOLS_URL.'/answer' => fn (HttpRequest $r) => $tool([
                'text' => ($r['just_verified'] ? 'Hemos encontrado tu información. ' : '')."Cliente {$r['contact_ref']} · {$r['intent']}: Saldo total pendiente: $430.00",
                'options' => [11, 12],
            ]),
            self::TOOLS_URL.'/option' => fn (HttpRequest $r) => $tool(['text' => "Detalle del artículo {$r['option_id']}"]),
        ]);
    }

    private function say(string $text, string $phone = self::PHONE): Conversation
    {
        $this->postJson('/api/webhooks/whatsapp/'.$this->channel->key, ['from' => $phone, 'body' => $text, 'name' => 'María'])->assertOk();

        return Conversation::where('channel_id', $this->channel->id)->where('phone', $phone)->firstOrFail();
    }

    private function lastBotReply(Conversation $conversation): string
    {
        return (string) $conversation->entries()->whereIn('sender_type', [SenderType::Bot->value, SenderType::System->value])->where('type', 'message')->latest('id')->value('body');
    }

    public function test_inbound_message_is_recorded_and_notified(): void
    {
        Contact::create(['tenant_id' => $this->channel->tenant_id, 'phone' => self::PHONE, 'contact_ref' => '151', 'name' => 'María López']);

        $c = $this->say('Hola');

        $this->assertSame('151', $c->contact_ref);
        $this->assertStringContainsString('Bienvenido(a) a Almacenes Prueba', $this->lastBotReply($c));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::WEBHOOK_URL
            && $r['event'] === 'message.received'
            && $r['data']['message']['body'] === 'Hola'
            && $r['data']['conversation']['contact_ref'] === '151'
            && $r['data']['is_new_conversation'] === true);

        // La respuesta del bot también se avisa, para que el sistema tenga la conversación completa
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::WEBHOOK_URL
            && $r['event'] === 'message.sent'
            && $r['data']['message']['sender_type'] === 'bot'
            && str_contains($r['data']['message']['body'], 'Bienvenido(a)')
            && $r['data']['conversation']['id'] === $c->id);
    }

    public function test_bot_verifies_identity_with_the_system_and_answers(): void
    {
        $c = $this->say('cuanto debo');
        $this->assertStringContainsString('ingresa tu número de DUI', $this->lastBotReply($c));

        $c = $this->say('012');
        $this->assertSame('El DUI debe tener 9 dígitos.', $this->lastBotReply($c));
        $this->assertSame(0, $c->chatbotSession->failed_attempts, 'Un formato inválido no cuenta como intento');

        $c = $this->say('01234567-8');
        $this->assertSame('Hemos encontrado tu información. Cliente 151 · balance: Saldo total pendiente: $430.00', $this->lastBotReply($c));
        $this->assertTrue($c->chatbotSession->fresh()->isVerified());
        $this->assertSame('151', $c->fresh()->contact_ref);

        $this->assertSame('Detalle del artículo 12', $this->lastBotReply($this->say('2')));
        $this->assertSame('Cliente 151 · installments: Saldo total pendiente: $430.00', $this->lastBotReply($this->say('cuotas pendientes')));

        // Las herramientas reciben peticiones firmadas con el secreto de la empresa
        $secret = $this->channel->tenant->webhook_secret;
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/answer')
            && Signature::verify($r->body(), $secret, (int) $r->header('X-Hub-Timestamp')[0], $r->header('X-Hub-Signature')[0]));
    }

    public function test_failed_verifications_lock_the_session_without_leaking_data(): void
    {
        $stranger = '50379998888';
        $this->say('saldo', $stranger);
        $this->say('01234567-8', $stranger);
        $this->say('01234567-8', $stranger);
        $c = $this->say('01234567-8', $stranger);

        $this->assertTrue($c->chatbotSession->fresh()->isLocked());
        $this->assertStringContainsString('bloqueamos la consulta', $this->lastBotReply($c));
        $this->assertSame(0, Message::where('phone', $stranger)->where('body', 'like', '%430%')->count());
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/answer'));
    }

    public function test_bot_says_unavailable_when_the_system_does_not_answer(): void
    {
        $this->toolsUp = false;

        $this->say('saldo');
        $c = $this->say('01234567-8');

        $this->assertStringContainsString('no podemos consultar tu información', $this->lastBotReply($c));
        $this->assertSame(0, $c->chatbotSession->failed_attempts);
    }

    public function test_handoff_agent_reply_and_return_to_bot_via_api(): void
    {
        $c = $this->say('Quiero hablar con una persona');
        $this->assertSame(ConversationStatus::PendingAgent, $c->status);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::WEBHOOK_URL && $r['event'] === 'conversation.handoff_requested');

        // El bot deja de responder
        $before = $c->entries()->where('sender_type', SenderType::Bot)->count();
        $this->say('¿hola? ¿cuánto debo?');
        $this->assertSame($before, $c->entries()->where('sender_type', SenderType::Bot)->count());

        $agent = ['ref' => '7', 'name' => 'Carlos'];
        $this->postJson("/api/v1/conversations/{$c->id}/messages", ['body' => 'Hola, soy Carlos.', 'agent' => $agent], $this->auth())
            ->assertCreated()->assertJsonPath('data.sender_type', 'agent')->assertJsonPath('data.status', 'delivered');
        $this->assertSame(ConversationStatus::InProgress, $c->fresh()->status);
        $this->assertSame('Carlos', $c->fresh()->assigned_agent_name);

        $this->postJson("/api/v1/conversations/{$c->id}/notes", ['body' => 'Pide prórroga', 'agent' => $agent], $this->auth())->assertCreated();
        $this->assertSame(0, Message::where('body', 'Pide prórroga')->count());

        $this->getJson("/api/v1/conversations/{$c->id}", $this->auth())->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonFragment(['type' => 'note', 'body' => 'Pide prórroga']);

        $this->postJson("/api/v1/conversations/{$c->id}/return-to-bot", ['agent' => $agent], $this->auth())->assertOk()->assertJsonPath('data.status', 'bot');
        $this->assertStringContainsString('Puedo ayudarte', $this->lastBotReply($this->say('menu')));
    }

    public function test_opt_out_keyword_registers_the_contact_and_notifies(): void
    {
        $c = $this->say('BAJA');

        $this->assertNotNull(Contact::where('tenant_id', $this->channel->tenant_id)->where('phone', self::PHONE)->value('opted_out_at'));
        $this->assertStringContainsString('dado de baja', $this->lastBotReply($c));
        Http::assertSent(fn (HttpRequest $r) => $r->url() === self::WEBHOOK_URL && $r['event'] === 'contact.opted_out' && $r['data']['phone'] === self::PHONE);
    }

    public function test_provider_webhook_is_idempotent_and_statuses_only_advance(): void
    {
        $meta = $this->makeChannel($this->channel->tenant, 'meta', ['phone_number_id' => '1', 'access_token' => 't', 'app_secret' => 'app-secret', 'verify_token' => 'verify-me']);

        $this->get("/api/webhooks/whatsapp/{$meta->key}?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=42")->assertOk()->assertSee('42');
        $this->get("/api/webhooks/whatsapp/{$meta->key}?hub_mode=subscribe&hub_verify_token=otro&hub_challenge=42")->assertForbidden();

        $payload = ['entry' => [['changes' => [['value' => [
            'contacts' => [['wa_id' => self::PHONE, 'profile' => ['name' => 'María']]],
            'messages' => [['from' => self::PHONE, 'id' => 'wamid.IN1', 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Hola']]],
        ]]]]]];
        $body = json_encode($payload);
        $headers = ['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'), 'Content-Type' => 'application/json'];

        $this->call('POST', "/api/webhooks/whatsapp/{$meta->key}", [], [], [], $this->transformHeadersToServerVars(['X-Hub-Signature-256' => 'sha256=mala']), $body)->assertForbidden();
        $this->call('POST', "/api/webhooks/whatsapp/{$meta->key}", [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
        $this->call('POST', "/api/webhooks/whatsapp/{$meta->key}", [], [], [], $this->transformHeadersToServerVars($headers), $body)->assertOk();
        $this->assertSame(1, Message::where('provider_message_id', 'wamid.IN1')->count());

        $out = Message::create(['channel_id' => $meta->id, 'direction' => 'outbound', 'sender_type' => 'system', 'phone' => self::PHONE, 'body' => 'x', 'provider' => 'meta', 'provider_message_id' => 'wamid.OUT1', 'status' => 'sent']);
        foreach (['read', 'delivered'] as $status) {
            $statusBody = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.OUT1', 'status' => $status, 'timestamp' => (string) time()]]]]]]]]);
            $this->call('POST', "/api/webhooks/whatsapp/{$meta->key}", [], [], [], $this->transformHeadersToServerVars(['X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', $statusBody, 'app-secret'), 'Content-Type' => 'application/json']), $statusBody)->assertOk();
        }
        $this->assertSame(MessageStatus::Read, $out->fresh()->status);
    }
}
