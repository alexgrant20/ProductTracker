@props(['variant' => 'secondary', 'size' => 'md', 'href' => null, 'icon' => null, 'align' => 'center', 'tone' => null])

@php
    $tag = $href === null ? 'button' : 'a';
    if ($tag === 'a') {
        $attributes = $attributes->except('disabled');
    }
@endphp

<{{ $tag }} {{ $attributes->class([
    'inline-flex shrink-0 cursor-pointer items-center gap-1.5 text-sm font-extrabold transition active:scale-95 focus-ring disabled:cursor-not-allowed disabled:opacity-50',
    'justify-center' => $align === 'center',
    'justify-start' => $align === 'start',
    'rounded-full' => in_array($size, ['step', 'step-lg'], true),
    'rounded-xl' => ! in_array($size, ['step', 'step-lg'], true),
    'min-h-11 px-4 py-2.5' => $size === 'md',
    'min-h-9 px-3 py-1.5' => $size === 'sm',
    'size-10' => in_array($size, ['icon', 'step-lg'], true),
    'size-9' => in_array($size, ['icon-sm', 'step'], true),
    'bg-ink text-leaf' => $variant === 'primary',
    'bg-surface ring-1 ring-line' => $variant === 'secondary',
    'text-ink' => $variant === 'secondary' && $tone === null,
    'text-muted' => $variant === 'ghost' && $tone === null,
    'text-moss' => $tone === 'moss',
    'text-berry-ink' => $variant === 'danger',
])->merge($href === null ? ['type' => 'button'] : ['href' => $href]) }}>
    @if ($icon)
        <x-icon :name="$icon" class="size-5 shrink-0" />
    @endif
    {{ $slot }}
</{{ $tag }}>
