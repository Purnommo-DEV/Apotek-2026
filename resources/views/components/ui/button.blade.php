@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
    'icon' => null,
])

@php
    $classes = [
        'primary' => 'ui-btn-primary inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-extrabold text-white',
        'secondary' => 'ui-btn-secondary inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-extrabold text-white',
        'info' => 'ui-btn-info inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-extrabold text-white',
        'warning' => 'ui-btn-warning inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-extrabold text-white',
        'danger' => 'ui-btn-danger inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-extrabold text-white',
        'ghost' => 'inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-extrabold text-slate-700 hover:bg-slate-50',
    ][$variant] ?? 'ui-btn-primary inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2 text-sm font-extrabold text-white';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="size-4" />
        @endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-ui.icon :name="$icon" class="size-4" />
        @endif
        {{ $slot }}
    </button>
@endif
