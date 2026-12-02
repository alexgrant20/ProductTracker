@props(['name' => null, 'label' => null])

<x-field :label="$label" :name="$name">
    <input {{ $attributes->class('control')->merge(['name' => $name]) }}>
</x-field>
