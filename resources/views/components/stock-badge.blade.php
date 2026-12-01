@props(['stock'])

<span {{ $attributes->class([
    'rounded-full px-2 py-0.5 text-xs font-semibold',
    'bg-rose-100 text-rose-700' => $stock === 0,
    'bg-amber-100 text-amber-700' => $stock > 0 && $stock <= config('app.low_stock'),
    'bg-slate-100 text-slate-600' => $stock > config('app.low_stock'),
]) }}>{{ $slot }}</span>
