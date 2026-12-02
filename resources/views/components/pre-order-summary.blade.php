@props(['order'])

<div {{ $attributes->class('space-y-1 text-sm') }}>
    <p>{{ $order->pickup_date->format('d M Y') }} @if ($order->pickup_time) · {{ substr($order->pickup_time, 0, 5) }} @endif</p>
    <p><strong>{{ $order->customer->name }}</strong> @if ($order->customer->phone) · {{ $order->customer->phone }} @endif</p>
    @foreach ($order->items as $item)
        <p class="break-words">{{ $item->product_name }} ×{{ $item->qty }}</p>
        @if ($item->options)<p class="break-words text-xs text-muted">{{ $item->options }}</p>@endif
    @endforeach
    <p class="tabular-nums">Total {{ idr($order->total) }} · Deposit {{ idr($order->deposit) }} · <strong>Balance {{ idr($order->total - $order->deposit) }}</strong></p>
</div>
