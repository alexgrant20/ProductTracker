@props(['tone' => 'neutral'])

<span {{ $attributes->class([
    'inline-flex max-w-full items-center rounded-full px-2.5 py-0.5 text-xs font-extrabold [overflow-wrap:anywhere]',
    'bg-line text-ink' => $tone === 'neutral',
    'bg-wheat text-wheat-ink' => $tone === 'wheat',
    'bg-sprout text-sprout-ink' => $tone === 'sprout',
    'bg-berry text-berry-ink' => $tone === 'berry',
]) }}>{{ $slot }}</span>
