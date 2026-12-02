@props(['name' => null, 'label' => null])

<x-field :label="$label" :name="$name">
    <select {{ $attributes->class('control')->merge(['name' => $name]) }}>{{ $slot }}</select>
</x-field>
