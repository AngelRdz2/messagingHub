<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen font-sans">
    <header class="bg-navy-900 text-white">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3">
            <a href="{{ route('channels.index') }}" wire:navigate class="flex items-center gap-2 font-semibold">
                <span class="grid size-8 place-items-center rounded-lg bg-indigo-600 text-sm">MH</span>
                Messaging Hub
            </a>
            <nav class="flex gap-1 text-sm">
                @foreach (['channels.index' => 'Números', 'tenants.index' => 'Empresas'] as $route => $label)
                    <a href="{{ route($route) }}" wire:navigate @class([
                        'rounded-lg px-3 py-1.5 transition',
                        'bg-white/15 font-semibold' => request()->routeIs(str_replace('.index', '.*', $route)),
                        'text-white/75 hover:bg-white/10 hover:text-white' => ! request()->routeIs(str_replace('.index', '.*', $route)),
                    ])>{{ $label }}</a>
                @endforeach
            </nav>
            <div class="ml-auto flex items-center gap-3 text-sm">
                <button type="button" title="Cambiar tema" class="rounded-lg px-2 py-1 text-white/75 hover:bg-white/10"
                    onclick="const d = document.documentElement.classList.toggle('dark'); try { localStorage.setItem('theme', d ? 'dark' : 'light') } catch {}">◐</button>
                <span class="hidden text-white/75 sm:inline">{{ auth()->user()?->name }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg px-3 py-1.5 text-white/75 hover:bg-white/10 hover:text-white">Salir</button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl space-y-6 px-4 py-6">
        @if (session('status'))
            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        {{ $slot }}
    </main>
</body>
</html>
