@props(['name' => null, 'label' => null, 'variant' => 'default', 'leadingIcon' => null])

@php
    $control = $attributes->class([
        'control',
        'w-auto' => $variant === 'fit',
        'w-14 px-1 py-1 text-center tabular-nums [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none' => $variant === 'quantity',
        'w-auto rounded-full bg-transparent p-1.5 text-xs ring-0 focus:ring-2' => $variant === 'date-chip',
        'pl-9' => $leadingIcon !== null,
    ])->merge(['name' => $name]);
@endphp

<x-field :label="$label" :name="$name">
    @if ($leadingIcon !== null)
        <div class="relative shrink-0">
            <x-icon :name="$leadingIcon" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
            <input {{ $control }}>
        </div>
    @else
        <input {{ $control }}>
    @endif
</x-field>
