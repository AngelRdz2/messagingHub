<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Empresas</h1>
            <p class="mt-1 text-sm text-slate-500">Cada sistema que usa el hub (CRM de cobranza, taller automotriz…) con su llave de API y la URL donde recibe los eventos.</p>
        </div>
        <x-button wire:click="create">Nueva empresa</x-button>
    </div>

    @if ($issued)
        <div class="space-y-3 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-sm text-amber-900">
            <p class="font-semibold">Guarda estos valores ahora: no se vuelven a mostrar ({{ $issued['tenant'] }})</p>
            <div>
                <p class="text-xs">Llave de API (en el sistema: “Llave de API” / HUB_API_KEY)</p>
                <code class="mt-1 block break-all rounded-lg bg-surface px-3 py-2 font-mono text-slate-900 select-all">{{ $issued['key'] }}</code>
            </div>
            @if ($issued['secret'])
                <div>
                    <p class="text-xs">Secreto de webhooks y herramientas (en el sistema: “Secreto de webhooks” / HUB_WEBHOOK_SECRET)</p>
                    <code class="mt-1 block break-all rounded-lg bg-surface px-3 py-2 font-mono text-slate-900 select-all">{{ $issued['secret'] }}</code>
                </div>
            @endif
            <x-button variant="secondary" size="sm" wire:click="dismissIssued">Ya los guardé</x-button>
        </div>
    @endif

    @if ($showForm)
        <x-card :title="$editingId ? 'Editar empresa' : 'Nueva empresa'">
            <form wire:submit="save" class="space-y-4">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-field label="Nombre del sistema" error="name" hint="Ej. “CRM Cobranza”.">
                        <x-input wire:model="name" :disabled="(bool) $editingId" />
                    </x-field>
                    <x-field label="Nombre comercial" error="companyName" hint="Lo usa el bot en sus mensajes (variable “empresa”).">
                        <x-input wire:model="companyName" />
                    </x-field>
                    <x-field label="Teléfono de la empresa" error="companyPhone"><x-input wire:model="companyPhone" /></x-field>
                    <x-field label="Correo de la empresa" error="companyEmail"><x-input type="email" wire:model="companyEmail" /></x-field>
                    <x-field label="URL de eventos (webhook del sistema)" error="webhookUrl" hint="Donde el sistema recibe mensajes y estados. CRM: https://<crm>/api/hub/webhook" class="sm:col-span-2">
                        <x-input wire:model="webhookUrl" class="font-mono" placeholder="https://crm.ejemplo.com/api/hub/webhook" />
                    </x-field>
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="isActive" class="rounded border-slate-300"> Empresa activa (sin esto su llave deja de funcionar)</label>
                <div class="flex justify-end gap-2">
                    <x-button variant="ghost" wire:click="$set('showForm', false)">Cancelar</x-button>
                    <x-button type="submit">Guardar</x-button>
                </div>
            </form>
        </x-card>
    @endif

    <x-card>
        @if ($tenants->isEmpty())
            <p class="py-6 text-center text-sm text-slate-500">Todavía no hay empresas.</p>
        @else
            <div class="-m-5 overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>Empresa</th><th>Llave</th><th>URL de eventos</th><th>Números</th><th>Roles del bot</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($tenants as $tenant)
                            <tr wire:key="tenant-{{ $tenant->id }}">
                                <td>
                                    <p class="font-medium text-slate-900">{{ $tenant->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $tenant->slug }} @unless ($tenant->is_active) · <span class="text-rose-600">inactiva</span> @endunless</p>
                                </td>
                                <td class="font-mono text-xs">{{ $tenant->api_key_prefix }}…</td>
                                <td class="max-w-64 truncate font-mono text-xs" title="{{ $tenant->webhook_url }}">{{ $tenant->webhook_url ?: '—' }}</td>
                                <td>{{ $tenant->channels_count }}</td>
                                <td class="text-xs">{{ $tenant->botRoles->pluck('name')->implode(', ') ?: '—' }}</td>
                                <td class="space-x-1 text-right whitespace-nowrap">
                                    <x-button variant="secondary" size="sm" wire:click="edit({{ $tenant->id }})">Editar</x-button>
                                    <x-button variant="ghost" size="sm" wire:click="rotateKey({{ $tenant->id }})" wire:confirm="¿Generar una llave nueva para {{ $tenant->name }}? La llave actual dejará de funcionar y habrá que ponerla en su sistema.">Renovar llave</x-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</div>
