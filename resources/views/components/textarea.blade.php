@props(['name' => null, 'label' => null])

<x-field :label="$label" :name="$name">
    <textarea {{ $attributes->class('control')->merge(['name' => $name]) }}>{{ $slot }}</textarea>
</x-field>
