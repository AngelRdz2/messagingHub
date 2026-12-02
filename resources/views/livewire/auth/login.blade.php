<div class="w-full max-w-sm">
    <div class="mb-6 text-center">
        <span class="mx-auto grid size-12 place-items-center rounded-2xl bg-indigo-600 font-semibold text-white">MH</span>
        <h1 class="mt-4 text-xl font-semibold text-slate-900">Messaging Hub</h1>
        <p class="mt-1 text-sm text-slate-500">Números de WhatsApp, empresas y bot</p>
    </div>

    <x-card>
        <form wire:submit="login" class="space-y-4">
            <x-field label="Correo electrónico" error="email">
                <x-input type="email" wire:model="email" autocomplete="username" autofocus />
            </x-field>
            <x-field label="Contraseña" error="password">
                <x-input type="password" wire:model="password" autocomplete="current-password" />
            </x-field>
            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" wire:model="remember" class="rounded border-slate-300"> Recordarme
            </label>
            <x-button type="submit" class="w-full" wire:loading.attr="disabled">Entrar</x-button>
        </form>
    </x-card>
</div>
