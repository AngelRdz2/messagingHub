<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Números de WhatsApp</h1>
            <p class="mt-1 text-sm text-slate-500">Cada número tiene su proveedor (Meta, Twilio o simulador), sus credenciales y el rol del bot que atiende.</p>
        </div>
        <x-button :href="route('channels.create')">Nuevo número</x-button>
    </div>

    <x-card>
        @if ($channels->isEmpty())
            <p class="py-6 text-center text-sm text-slate-500">Todavía no hay números. Crea una empresa y luego registra su número.</p>
        @else
            <div class="-m-5 overflow-x-auto">
                <table class="table-base">
                    <thead>
                        <tr><th>Número</th><th>Empresa</th><th>Proveedor</th><th>Bot</th><th>Estado</th><th></th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($channels as $channel)
                            <tr wire:key="channel-{{ $channel->id }}">
                                <td>
                                    <p class="font-medium text-slate-900">{{ $channel->name }}</p>
                                    <p class="font-mono text-xs text-slate-500">{{ $channel->phone_number ?: '—' }} · {{ $channel->key }}</p>
                                </td>
                                <td>{{ $channel->tenant->name }}</td>
                                <td>
                                    <x-badge :color="['simulator' => 'amber', 'meta' => 'green', 'twilio' => 'red'][$channel->provider] ?? 'slate'">
                                        {{ \App\WhatsApp\ProviderFields::LABELS[$channel->provider] ?? $channel->provider }}
                                    </x-badge>
                                </td>
                                <td>{{ $channel->botRole?->name ?? 'Sin bot' }}</td>
                                <td><x-badge :color="$channel->is_active ? 'green' : 'slate'">{{ $channel->is_active ? 'Activo' : 'Inactivo' }}</x-badge></td>
                                <td class="text-right"><x-button variant="secondary" size="sm" :href="route('channels.edit', $channel)">Configurar</x-button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</div>
