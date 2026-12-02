@props(['title' => null])

<div {{ $attributes->class('min-w-0 rounded-2xl bg-surface p-4 ring-1 ring-line') }}>
    @if ($title)
        <h2 class="mb-3 font-extrabold">{{ $title }}</h2>
    @endif
    {{ $slot }}
</div>
