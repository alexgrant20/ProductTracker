@props(['active' => false, 'href' => null, 'as' => 'button'])

@php
    $tag = $href === null ? $as : 'a';
    $state = match ($tag) {
        'button' => ['type' => 'button', 'aria-pressed' => $active ? 'true' : 'false'],
        'a' => ['href' => $href, 'aria-current' => $active ? 'page' : null],
        default => [],
    };
@endphp

<{{ $tag }} {{ $attributes->class([
    'inline-flex min-h-9 cursor-pointer items-center rounded-full text-sm font-medium focus-ring',
    'shrink-0 whitespace-nowrap px-3 py-1.5' => $tag !== 'label',
    'bg-sprout text-moss ring-1 ring-inset ring-leaf' => $active,
    'bg-surface text-muted ring-1 ring-inset ring-line' => ! $active,
])->merge($state) }}>{{ $slot }}</{{ $tag }}>
