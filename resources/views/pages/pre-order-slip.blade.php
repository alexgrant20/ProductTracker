<?php

use App\Models\PreOrder;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Order slip')] class extends Component
{
    public PreOrder $preOrder;

    public function with(): array
    {
        $order = $this->preOrder->load('customer', 'items');
        $status = match ($order->status) {
            'picked_up' => 'Picked up',
            'cancelled' => 'Cancelled',
            default => 'Open',
        };
        $pickup = $order->pickup_date->format('d M Y').($order->pickup_time ? ' '.substr($order->pickup_time, 0, 5) : '');
        $items = $order->items->map(fn ($item) => "{$item->product_name}".($item->options ? " ({$item->options})" : '')." x{$item->qty} = ".idr($item->subtotal));
        $depositMethod = $order->deposit_method ? ' ('.$order->deposit_method->label().')' : '';
        $text = "GraciaBakeHouse\nPre-order #{$order->id} · {$status}\n{$order->customer->name}\nPickup {$pickup}\n\n"
            .$items->join("\n")."\n\nTotal ".idr($order->total)."\nDeposit{$depositMethod} ".idr($order->deposit)
            ."\nBalance due ".idr($order->total - $order->deposit);

        return ['status' => $status, 'pickup' => $pickup, 'shareText' => $text, 'depositMethod' => $depositMethod];
    }
};
?>

<div class="mx-auto max-w-sm space-y-4">
    <div class="rounded-xl bg-white p-6 font-mono text-sm shadow-sm print:shadow-none">
        <header class="text-center">
            <p class="text-lg font-bold">GraciaBakeHouse</p>
            <h1 class="font-bold">Pre-order #{{ $preOrder->id }}</h1>
            <p>{{ $status }}</p>
            <p>{{ $preOrder->customer->name }}</p>
            <p>Pickup {{ $pickup }}</p>
        </header>
        <div class="my-3 border-y border-dashed border-slate-300 py-3">
            @foreach ($preOrder->items as $item)
                <div class="break-words">{{ $item->product_name }}</div>
                @if ($item->options)
                    <div class="break-words text-xs text-slate-500">{{ $item->options }}</div>
                @endif
                <div class="flex justify-between text-slate-600">
                    <span>{{ $item->qty }} × {{ idr($item->price) }}</span><span>{{ idr($item->subtotal) }}</span>
                </div>
            @endforeach
        </div>
        <div class="flex justify-between font-bold"><span>Total</span><span>{{ idr($preOrder->total) }}</span></div>
        <div class="flex justify-between"><span>Deposit{{ $depositMethod }}</span><span>{{ idr($preOrder->deposit) }}</span></div>
        <div class="flex justify-between"><span>Balance due</span><span>{{ idr($preOrder->total - $preOrder->deposit) }}</span></div>
        @if ($preOrder->note) <p class="mt-3">{{ $preOrder->note }}</p> @endif
    </div>
    <div class="grid grid-cols-2 gap-2 print:hidden">
        <button onclick="window.print()" class="btn border border-slate-300 bg-white">Print</button>
        <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener" class="btn border border-slate-300 bg-white">Share</a>
        @if ($preOrder->status === 'open')
            <a href="{{ route('cashier', ['pre_order' => $preOrder->id], absolute: false) }}" wire:navigate class="btn col-span-2 bg-emerald-700 text-white">Edit</a>
        @endif
    </div>
</div>
