<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('channels.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← Números</a>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">{{ $channel ? $channel->name : 'Nuevo número de WhatsApp' }}</h1>
            @if ($channel)
                <p class="mt-1 font-mono text-xs text-slate-500">{{ $channel->key }}</p>
            @endif
        </div>
    </div>

    @if ($tenants->isEmpty())
        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Primero crea la empresa (sistema) que usará este número en <a href="{{ route('tenants.index') }}" wire:navigate class="font-semibold underline">Empresas</a>.
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        <x-card title="Proveedor" description="Por dónde se envían y reciben los mensajes de este número.">
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                @foreach (\App\WhatsApp\ProviderFields::LABELS as $name => $label)
                    <label wire:key="provider-{{ $name }}" @class(['cursor-pointer rounded-xl border-2 p-4 transition', 'border-indigo-500 bg-indigo-50/50' => $provider === $name, 'border-slate-200 hover:border-slate-300' => $provider !== $name])>
                        <input type="radio" wire:model.live="provider" value="{{ $name }}" class="sr-only">
                        <p class="font-semibold text-slate-900">{{ $label }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ \App\WhatsApp\ProviderFields::DESCRIPTIONS[$name] }}</p>
                    </label>
                @endforeach
            </div>
        </x-card>

        <x-card title="Datos del número">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <x-field label="Empresa" error="tenantId">
                    <x-select wire:model.live="tenantId" :options="$tenants" placeholder="Selecciona la empresa" />
                </x-field>
                <x-field label="Nombre" error="name" hint="Para identificarlo, ej. “WhatsApp cobranza”.">
                    <x-input wire:model="name" />
                </x-field>
                <x-field label="Número de WhatsApp" error="phoneNumber" :hint="$provider === 'twilio' ? 'Número remitente de Twilio, formato internacional (ej. +14155238886).' : 'Formato internacional, ej. +503 7000 0000.'">
                    <x-input wire:model="phoneNumber" class="font-mono" placeholder="+503 7000 0000" />
                </x-field>
                <x-field label="Envíos por minuto" error="rateLimit" hint="Respeta los límites del proveedor y evita bloqueos.">
                    <x-input type="number" min="1" max="1000" wire:model="rateLimit" />
                </x-field>
                <x-field label="Rol del bot" error="botRoleId" hint="Quién atiende a los clientes que escriben a este número. Sin bot, las conversaciones van directo a un asesor.">
                    <x-select wire:model="botRoleId" :options="$roles" placeholder="Sin bot" />
                </x-field>
                <x-field label="Estado">
                    <label class="flex items-center gap-2 py-2 text-sm text-slate-700">
                        <input type="checkbox" wire:model="isActive" class="rounded border-slate-300"> Número activo
                    </label>
                </x-field>
            </div>
        </x-card>

        @if ($definitions !== [])
            <x-card :title="'Credenciales · '.\App\WhatsApp\ProviderFields::LABELS[$provider]" description="Se guardan cifradas. Los campos secretos vacíos conservan el valor guardado.">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @foreach ($definitions as $field => $definition)
                        <x-field wire:key="field-{{ $provider }}-{{ $field }}" :label="$definition['label']" :error="($definition['secret'] ? 'secrets.' : 'fields.').$field" :hint="$definition['hint']">
                            @if ($definition['secret'])
                                <x-input type="password" autocomplete="off" class="font-mono" wire:model="secrets.{{ $field }}"
                                    :placeholder="in_array($field, $storedSecrets, true) ? '•••••••• (guardado, cifrado)' : 'No configurado'" />
                            @else
                                <x-input wire:model="fields.{{ $field }}" class="font-mono" :type="$field === 'failure_rate' ? 'number' : 'text'" />
                            @endif
                        </x-field>
                    @endforeach
                </div>
            </x-card>
        @endif

        <div class="flex justify-end">
            <x-button type="submit" wire:loading.attr="disabled" wire:target="save">Guardar número</x-button>
        </div>
    </form>

    @if ($channel)
        @if ($channel->provider !== 'simulator')
            <x-card title="Webhook del proveedor" description="Registra esta URL para que lleguen los mensajes de los clientes y los estados de entrega.">
                <code class="block break-all rounded-lg bg-slate-50 px-3 py-2 font-mono text-sm text-indigo-700">{{ $channel->webhookUrl() }}</code>
                <div class="mt-3 space-y-1 text-xs text-slate-600">
                    @if ($channel->provider === 'meta')
                        <p>Meta for Developers › WhatsApp › Configuración › Webhook: pega la URL, usa el mismo <strong>Verify token</strong> de arriba y suscribe el campo <code>messages</code>.</p>
                    @else
                        <p>Twilio Console › tu número (o Sandbox settings) › “When a message comes in”: pega la URL con método POST.</p>
                    @endif
                    @unless (\App\WhatsApp\Providers\TwilioProvider::isPublicUrl($channel->webhookUrl()))
                        <p class="text-amber-700">La URL no es HTTPS pública: se pueden <strong>enviar</strong> mensajes, pero las respuestas de los clientes no llegarán hasta configurar un dominio con HTTPS (HUB_PUBLIC_URL).</p>
                    @endunless
                </div>
            </x-card>
        @endif

        <x-card title="Probar envío" description="Envía un mensaje de prueba con la configuración guardada.">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
                <x-field label="Número de prueba" error="testNumber" class="flex-1">
                    <x-input wire:model="testNumber" placeholder="7000-0000" />
                </x-field>
                <x-button variant="secondary" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest">Enviar prueba</x-button>
            </div>
            @if ($testResult)
                <p @class(['mt-3 rounded-lg px-3 py-2 text-sm', 'bg-emerald-50 text-emerald-800' => $testResult['ok'], 'bg-rose-50 text-rose-700' => ! $testResult['ok']])>{{ $testResult['message'] }}</p>
            @endif
        </x-card>
    @endif
</div>
