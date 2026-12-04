@props(['title', 'date' => true])

<header {{ $attributes->class('flex flex-wrap items-center justify-between gap-3') }}>
    <div class="min-w-0">
        @if ($date)
            <p class="text-xs font-medium text-muted">{{ now()->format('l, j F') }}</p>
        @endif
        <h1 class="text-[22px] leading-tight font-semibold tracking-tight [overflow-wrap:anywhere]">{{ $title }}</h1>
    </div>
    {{ $slot }}
</header>
