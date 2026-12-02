<?php

namespace App\Livewire\Channels;

use App\Models\BotRole;
use App\Models\Channel;
use App\Models\Tenant;
use App\Support\Phone;
use App\WhatsApp\ProviderFields;
use App\WhatsApp\WhatsAppManager;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Alta y configuración de un número de WhatsApp: proveedor, credenciales (cifradas), rol del bot y prueba de envío.
 */
#[Title('Número de WhatsApp')]
class Form extends Component
{
    #[Locked]
    public ?int $channelId = null;

    public string $tenantId = '';

    public string $name = '';

    public string $provider = 'meta';

    public string $phoneNumber = '';

    public int $rateLimit = 60;

    public string $botRoleId = '';

    public bool $isActive = true;

    /** @var array<string, string> datos no secretos del proveedor */
    public array $fields = [];

    /** @var array<string, string> secretos escritos ahora (vacío = conservar el guardado) */
    public array $secrets = [];

    public string $testNumber = '';

    /** @var array{ok: bool, message: string}|null */
    public ?array $testResult = null;

    public function mount(?Channel $channel = null): void
    {
        if ($channel?->exists) {
            $channel->refresh();
            $this->channelId = $channel->id;
            $this->tenantId = (string) $channel->tenant_id;
            $this->name = $channel->name;
            $this->provider = $channel->provider;
            $this->phoneNumber = (string) $channel->phone_number;
            $this->rateLimit = $channel->rate_limit_per_minute;
            $this->botRoleId = (string) $channel->bot_role_id;
            $this->isActive = $channel->is_active;
        } else {
            $this->tenantId = (string) (Tenant::orderBy('id')->value('id') ?? '');
        }

        $this->loadFields();
    }

    public function updatedProvider(): void
    {
        $this->resetValidation();
        $this->loadFields();
    }

    public function updatedTenantId(): void
    {
        $this->botRoleId = '';
    }

    public function save()
    {
        $channel = $this->channel();
        $stored = $channel && $channel->provider === $this->provider ? ($channel->credentials ?? []) : [];

        $rules = [
            'tenantId' => ['required', Rule::exists('tenants', 'id')],
            'name' => ['required', 'string', 'max:120'],
            'provider' => ['required', Rule::in(array_keys(WhatsAppManager::PROVIDERS))],
            'phoneNumber' => [$this->provider === 'twilio' ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[\d\s\-\+\(\)]{8,20}$/'],
            'rateLimit' => ['required', 'integer', 'min:1', 'max:1000'],
            'botRoleId' => ['nullable', Rule::exists('bot_roles', 'id')->where('tenant_id', (int) $this->tenantId)],
            'isActive' => ['boolean'],
        ];
        $attributes = ['tenantId' => 'empresa', 'name' => 'nombre', 'phoneNumber' => 'número', 'rateLimit' => 'límite por minuto', 'botRoleId' => 'rol del bot'];

        foreach (ProviderFields::for($this->provider) as $field => $definition) {
            if ($definition['secret']) {
                // Un secreto es obligatorio solo si no hay uno guardado.
                $rules["secrets.$field"] = [$definition['required'] && blank($stored[$field] ?? null) ? 'required' : 'nullable', 'string', 'max:1000'];
                $attributes["secrets.$field"] = $definition['label'];
            } else {
                $rules["fields.$field"] = [$definition['required'] ? 'required' : 'nullable', $field === 'failure_rate' ? 'integer' : 'string', $field === 'failure_rate' ? 'between:0,100' : 'max:191'];
                $attributes["fields.$field"] = $definition['label'];
            }
        }

        $this->validate($rules, attributes: $attributes);

        $credentials = [];
        foreach (ProviderFields::for($this->provider) as $field => $definition) {
            $value = $definition['secret'] ? trim((string) ($this->secrets[$field] ?? '')) : trim((string) ($this->fields[$field] ?? ''));
            if ($definition['secret'] && $value === '') {
                $value = (string) ($stored[$field] ?? '');
            }
            if ($value !== '') {
                $credentials[$field] = $field === 'failure_rate' ? (int) $value : $value;
            }
        }

        $data = [
            'tenant_id' => (int) $this->tenantId,
            'name' => $this->name,
            'provider' => $this->provider,
            'phone_number' => $this->phoneNumber !== '' ? '+'.Phone::normalize($this->phoneNumber) : null,
            'credentials' => $credentials,
            'rate_limit_per_minute' => $this->rateLimit,
            'bot_role_id' => $this->botRoleId !== '' ? (int) $this->botRoleId : null,
            'is_active' => $this->isActive,
        ];

        $channel = $channel ? tap($channel)->update($data) : Channel::create($data);
        session()->flash('status', "Número “{$channel->name}” guardado.");

        return $this->redirectRoute('channels.edit', $channel, navigate: true);
    }

    public function sendTest(WhatsAppManager $whatsapp): void
    {
        $this->validate(['testNumber' => ['required', 'regex:/^[\d\s\-\+\(\)]{8,20}$/']], attributes: ['testNumber' => 'número de prueba']);
        $channel = $this->channel();
        if (! $channel) {
            return;
        }

        $channel->loadMissing('tenant');
        $result = $whatsapp->for($channel)->sendText((string) Phone::normalize($this->testNumber), 'Mensaje de prueba de '.$channel->tenant->setting('company.name').' desde el hub de mensajería. Si lo recibiste, el número está bien configurado.');

        $this->testResult = $result->success
            ? ['ok' => true, 'message' => 'Enviado. Id del proveedor: '.$result->providerMessageId.($channel->isSimulated() ? ' (simulación: no se envió a WhatsApp)' : '')]
            : ['ok' => false, 'message' => "{$result->errorCode}: {$result->errorMessage}"];
    }

    private function channel(): ?Channel
    {
        return $this->channelId ? Channel::findOrFail($this->channelId) : null;
    }

    private function loadFields(): void
    {
        $channel = $this->channel();
        $stored = $channel && $channel->provider === $this->provider ? ($channel->credentials ?? []) : [];

        $this->fields = [];
        $this->secrets = [];
        foreach (ProviderFields::for($this->provider) as $field => $definition) {
            if ($definition['secret']) {
                $this->secrets[$field] = '';
            } else {
                $this->fields[$field] = (string) ($stored[$field] ?? ($field === 'failure_rate' ? 0 : ''));
            }
        }
    }

    public function render()
    {
        $channel = $this->channel();
        $stored = $channel && $channel->provider === $this->provider ? ($channel->credentials ?? []) : [];

        return view('livewire.channels.form', [
            'channel' => $channel,
            'tenants' => Tenant::orderBy('name')->pluck('name', 'id'),
            'roles' => $this->tenantId !== '' ? BotRole::where('tenant_id', (int) $this->tenantId)->orderBy('name')->pluck('name', 'id') : collect(),
            'definitions' => ProviderFields::for($this->provider),
            'storedSecrets' => collect(ProviderFields::for($this->provider))->filter(fn ($d, $f) => $d['secret'] && filled($stored[$f] ?? null))->keys()->all(),
        ]);
    }
}
