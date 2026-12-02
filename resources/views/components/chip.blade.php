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
    'inline-flex min-h-9 cursor-pointer items-center rounded-full px-3 py-1.5 text-sm font-extrabold focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2',
    'shrink-0 whitespace-nowrap' => $tag !== 'label',
    'bg-leaf text-ink' => $active,
    'bg-surface text-muted ring-1 ring-inset ring-line' => ! $active,
])->merge($state) }}>{{ $slot }}</{{ $tag }}>
