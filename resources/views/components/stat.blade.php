@props(['label', 'value', 'icon' => null, 'tone' => 'default', 'tint' => 'sprout', 'href' => null])

@php
    $tag = $href === null ? 'div' : 'a';
    $hero = $tone === 'hero';
    $tile = $hero ? 'bg-leaf text-ink' : match ($tint) {
        'wheat' => 'bg-wheat text-wheat-ink',
        'berry' => 'bg-berry text-berry-ink',
        default => 'bg-sprout text-moss',
    };
@endphp

<{{ $tag }} {{ $attributes->class([
    'flex min-w-0 items-center gap-3 rounded-2xl p-4',
    'bg-ink text-panel' => $hero,
    'bg-surface text-ink ring-1 ring-line' => ! $hero,
    'focus-ring' => $href !== null,
])->merge($href === null ? [] : ['href' => $href, 'wire:navigate' => true]) }}>
    @if ($icon)
        <span class="grid size-[42px] shrink-0 place-items-center rounded-xl {{ $tile }}">
            <x-icon :name="$icon" class="size-5" />
        </span>
    @endif
    <div class="min-w-0">
        <div @class(['text-xs font-bold', 'text-leaf' => $hero, 'text-muted' => ! $hero])>{{ $label }}</div>
        <div class="text-lg font-extrabold tabular-nums [overflow-wrap:anywhere]">{{ $value }}</div>
    </div>
</{{ $tag }}>
