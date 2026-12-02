@props(['name', 'category' => null, 'size' => 'md'])

@php
    $normalized = mb_strtolower($category ?? '');
    [$icon, $tone] = match (true) {
        \Illuminate\Support\Str::contains($normalized, ['bread', 'roti', 'bun']) => ['bread', 'wheat'],
        \Illuminate\Support\Str::contains($normalized, ['cake', 'kue', 'brownie', 'pastry']) => ['cake', 'berry'],
        \Illuminate\Support\Str::contains($normalized, ['drink', 'minum', 'coffee', 'kopi', 'tea', 'teh']) => ['cup', 'sprout'],
        default => [null, $normalized === '' ? 'sprout' : ['wheat', 'sprout', 'berry'][crc32($category) % 3]],
    };
@endphp

<span {{ $attributes->class([
    'grid shrink-0 place-items-center font-extrabold',
    'size-[52px] rounded-[14px] text-xl' => $size === 'md',
    'size-[38px] rounded-[10px] text-sm' => $size === 'sm',
    'bg-wheat text-wheat-ink' => $tone === 'wheat',
    'bg-sprout text-sprout-ink' => $tone === 'sprout',
    'bg-berry text-berry-ink' => $tone === 'berry',
])->merge(['aria-hidden' => 'true']) }}>@if ($icon)<x-icon :name="$icon" :class="$size === 'sm' ? 'size-5' : 'size-[26px]'" />@else{{ mb_strtoupper(mb_substr($name, 0, 1)) }}@endif</span>
