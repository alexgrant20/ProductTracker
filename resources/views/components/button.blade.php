@props(['variant' => 'secondary', 'size' => 'md', 'href' => null, 'icon' => null, 'disabled' => false])

@php
    $tag = $href === null ? 'button' : 'a';
@endphp

<{{ $tag }} {{ $attributes->class([
    'inline-flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-xl text-sm font-extrabold transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50',
    'min-h-11 px-4 py-2.5' => $size === 'md',
    'min-h-9 px-3 py-1.5' => $size === 'sm',
    'size-10' => $size === 'icon',
    'bg-ink text-leaf' => $variant === 'primary',
    'bg-surface text-ink ring-1 ring-line' => $variant === 'secondary',
    'text-muted' => $variant === 'ghost',
    'text-berry-ink' => $variant === 'danger',
])->merge($href === null ? ['type' => 'button'] : ['href' => $href]) }} @disabled($href === null && $disabled)>
    @if ($icon)
        <x-icon :name="$icon" class="size-5 shrink-0" />
    @endif
    {{ $slot }}
</{{ $tag }}>
