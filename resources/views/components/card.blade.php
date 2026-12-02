@props(['title' => null, 'tone' => 'surface', 'padding' => 'md'])

<div {{ $attributes->class([
    'min-w-0 rounded-2xl ring-1 ring-line',
    'bg-surface' => $tone === 'surface',
    'bg-berry text-sm text-berry-ink' => $tone === 'berry',
    'bg-sprout text-sm text-sprout-ink' => $tone === 'sprout',
    'p-2' => $padding === 'sm',
    'p-4' => $padding === 'md',
    'p-6' => $padding === 'lg',
]) }}>
    @if ($title)
        <h2 class="mb-3 font-extrabold">{{ $title }}</h2>
    @endif
    {{ $slot }}
</div>
