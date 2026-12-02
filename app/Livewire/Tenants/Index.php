<?php

namespace App\Livewire\Tenants;

use App\Models\Tenant;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Empresas (sistemas) que usan el hub: llave de API, URL donde reciben los eventos y datos que usa el bot.
 * La llave y el secreto solo se muestran al crearlos o renovarlos.
 */
#[Title('Empresas')]
class Index extends Component
{
    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $companyName = '';

    public string $companyPhone = '';

    public string $companyEmail = '';

    public string $webhookUrl = '';

    public bool $isActive = true;

    /** @var array{tenant: string, key: string, secret: ?string}|null valores que se muestran una sola vez */
    public ?array $issued = null;

    public function create(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'name', 'companyName', 'companyPhone', 'companyEmail', 'webhookUrl', 'issued');
        $this->isActive = true;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $tenant = Tenant::findOrFail($id);
        $this->resetValidation();
        $this->issued = null;
        $this->editingId = $tenant->id;
        $this->name = $tenant->name;
        $this->companyName = (string) $tenant->setting('company.name');
        $this->companyPhone = (string) $tenant->setting('company.phone');
        $this->companyEmail = (string) $tenant->setting('company.email');
        $this->webhookUrl = (string) $tenant->webhook_url;
        $this->isActive = $tenant->is_active;
        $this->showForm = true;
    }

    public function save(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, \Closure $fail) {
                $taken = Tenant::where('slug', Str::slug((string) $value))->when($this->editingId, fn ($q) => $q->whereKeyNot($this->editingId))->exists();
                if ($taken) {
                    $fail('Ya existe una empresa con ese nombre.');
                }
            }],
            'companyName' => ['nullable', 'string', 'max:150'],
            'companyPhone' => ['nullable', 'string', 'max:30'],
            'companyEmail' => ['nullable', 'email', 'max:150'],
            'webhookUrl' => ['nullable', 'url', 'max:500'],
            'isActive' => ['boolean'],
        ], attributes: ['name' => 'nombre', 'companyName' => 'nombre comercial', 'webhookUrl' => 'URL de eventos']);

        $tenant = $this->editingId ? Tenant::findOrFail($this->editingId) : new Tenant(['slug' => Str::slug($this->name), 'webhook_secret' => 'whsec_'.Str::random(40)]);
        $tenant->fill([
            'name' => $this->name,
            'webhook_url' => $this->webhookUrl ?: null,
            'is_active' => $this->isActive,
            'settings' => array_merge($tenant->settings ?? [], [
                'company.name' => $this->companyName ?: $this->name,
                'company.phone' => $this->companyPhone,
                'company.email' => $this->companyEmail,
            ]),
        ]);

        $key = $tenant->exists ? null : $tenant->issueApiKey();
        $tenant->save();

        $this->showForm = false;
        $this->issued = $key ? ['tenant' => $tenant->name, 'key' => $key, 'secret' => $tenant->webhook_secret] : null;
        session()->flash('status', "Empresa “{$tenant->name}” guardada.");
    }

    /** Genera una llave nueva; la anterior deja de funcionar de inmediato. */
    public function rotateKey(int $id): void
    {
        $tenant = Tenant::findOrFail($id);
        $key = $tenant->issueApiKey();
        $tenant->save();

        $this->showForm = false;
        $this->issued = ['tenant' => $tenant->name, 'key' => $key, 'secret' => null];
    }

    public function dismissIssued(): void
    {
        $this->issued = null;
    }

    public function render()
    {
        return view('livewire.tenants.index', [
            'tenants' => Tenant::withCount('channels')->with('botRoles:id,tenant_id,name')->orderBy('name')->get(),
        ]);
    }
}
