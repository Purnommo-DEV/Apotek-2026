@props([
    'title' => null,
    'description' => null,
    'accent' => null,
])

<section {{ $attributes->merge(['class' => 'ui-card rounded-2xl border border-slate-200 bg-white shadow-sm']) }}>
    @if ($title || $description || isset($actions))
        <div class="flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                @if ($title)
                    <h2 class="text-base font-extrabold text-slate-950">{{ $title }}</h2>
                @endif
                @if ($description)
                    <p class="mt-1 text-sm text-slate-500">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    @if ($accent)
        <div class="h-1 rounded-t-2xl {{ $accent }}"></div>
    @endif

    <div class="p-5">
        {{ $slot }}
    </div>
</section>
