@props(['title' => null, 'description' => null])

<div {{ $attributes->class(['rounded-2xl border border-slate-200/80 bg-surface shadow-card']) }}>
    @if ($title || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
            <div class="min-w-0">
                <h2 class="text-sm font-semibold text-slate-900">{{ $title }}</h2>
                @if ($description)
                    <p class="mt-0.5 text-xs text-slate-500">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div class="p-5">{{ $slot }}</div>
</div>
