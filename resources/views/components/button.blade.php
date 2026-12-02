@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'button'])

@php
    $variants = [
        'primary' => 'bg-indigo-600 text-white shadow-sm hover:bg-indigo-500',
        'secondary' => 'bg-surface text-slate-700 shadow-xs ring-1 ring-inset ring-slate-300 hover:bg-slate-50',
        'danger' => 'bg-rose-600 text-white shadow-sm hover:bg-rose-500',
        'ghost' => 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
    ];
    $sizes = ['sm' => 'gap-1.5 rounded-lg px-2.5 py-1.5 text-xs', 'md' => 'gap-2 rounded-lg px-3.5 py-2 text-sm'];
    $classes = 'inline-flex items-center justify-center font-semibold transition disabled:opacity-50 disabled:pointer-events-none '
        .($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp

@if ($href)
    <a href="{{ $href }}" wire:navigate {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
