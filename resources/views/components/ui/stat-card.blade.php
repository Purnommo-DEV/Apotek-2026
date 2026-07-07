@props([
    'label',
    'value',
    'caption' => null,
    'icon' => 'activity',
    'gradient' => 'ui-gradient-emerald',
    'href' => null,
])

@php
    $classes = 'ui-stat-card ui-stat-card-brand '.$gradient.($href ? ' transition hover:-translate-y-0.5' : '');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-sm font-bold text-white/75">{{ $label }}</p>
                <p class="mt-2 line-clamp-2 text-xl font-extrabold text-white">{{ $value }}</p>
                @if ($caption)
                    <p class="mt-1 text-xs font-semibold leading-5 text-white/75">{{ $caption }}</p>
                @endif
            </div>
            <span class="flex size-10 items-center justify-center rounded-xl bg-white/16 text-white">
                <x-ui.icon :name="$icon" class="size-5" />
            </span>
        </div>
    </a>
@else
    <section {{ $attributes->merge(['class' => $classes]) }}>
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-sm font-bold text-white/75">{{ $label }}</p>
                <p class="mt-2 line-clamp-2 text-xl font-extrabold text-white">{{ $value }}</p>
                @if ($caption)
                    <p class="mt-1 text-xs font-semibold leading-5 text-white/75">{{ $caption }}</p>
                @endif
            </div>
            <span class="flex size-10 items-center justify-center rounded-xl bg-white/16 text-white">
                <x-ui.icon :name="$icon" class="size-5" />
            </span>
        </div>
    </section>
@endif
