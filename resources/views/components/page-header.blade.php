@props(['title', 'date' => true])

<header {{ $attributes->class('flex flex-wrap items-center justify-between gap-3') }}>
    <div class="min-w-0">
        @if ($date)
            <p class="text-xs font-bold text-muted">{{ now()->format('l, j F') }}</p>
        @endif
        <h1 class="text-[26px] leading-tight font-extrabold tracking-tight [overflow-wrap:anywhere]">{{ $title }}</h1>
    </div>
    {{ $slot }}
</header>
