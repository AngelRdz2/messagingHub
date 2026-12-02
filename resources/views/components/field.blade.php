@props(['label' => null, 'error' => null, 'hint' => null])

<div {{ $attributes->class(['space-y-1.5']) }}>
    @if ($label)
        <label class="block text-[13px] font-medium text-slate-700">{{ $label }}</label>
    @endif
    {{ $slot }}
    @if ($error)
        @error($error)
            <p class="text-xs text-rose-600">{{ $message }}</p>
        @enderror
    @endif
    @if ($hint)
        <p class="text-xs text-slate-500">{{ $hint }}</p>
    @endif
</div>
