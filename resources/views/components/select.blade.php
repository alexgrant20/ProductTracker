@props(['name' => null, 'label' => null, 'variant' => 'default'])

<x-field :label="$label" :name="$name">
    <select {{ $attributes->class(['control', 'w-auto' => $variant === 'fit'])->merge(['name' => $name]) }}>{{ $slot }}</select>
</x-field>
