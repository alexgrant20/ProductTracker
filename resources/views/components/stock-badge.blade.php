@props(['stock'])

<x-pill :tone="$stock === 0 ? 'berry' : ($stock <= config('app.low_stock') ? 'wheat' : 'neutral')" {{ $attributes }}>{{ $slot }}</x-pill>
