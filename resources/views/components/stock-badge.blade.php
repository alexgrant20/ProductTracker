@props(['stock'])

@if ($stock > config('app.low_stock'))
    <span {{ $attributes->class('text-xs text-muted tabular-nums') }}>{{ $slot }}</span>
@else
    <x-pill :tone="$stock === 0 ? 'berry' : 'wheat'" {{ $attributes }}>{{ $slot }}</x-pill>
@endif
