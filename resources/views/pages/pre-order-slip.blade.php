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

<x-panel class="mx-auto max-w-md space-y-4">
    <x-page-header title="Pre-order slip" class="print:hidden" />
    <div class="rounded-2xl bg-surface p-6 font-mono text-sm ring-1 ring-line print:shadow-none print:ring-0 print:text-black print:[&_*]:text-black">
        <header class="text-center">
            <p class="text-lg font-semibold">GraciaBakeHouse</p>
            <h1 class="font-semibold">Pre-order #{{ $preOrder->id }}</h1>
            <p>{{ $status }}</p>
            <p>{{ $preOrder->customer->name }}</p>
            <p>Pickup {{ $pickup }}</p>
        </header>
        <div class="my-3 border-y border-dashed border-line py-3 print:border-black">
            @foreach ($preOrder->items as $item)
                <div class="break-words">{{ $item->product_name }}</div>
                @if ($item->options)
                    <div class="break-words text-xs text-muted">{{ $item->options }}</div>
                @endif
                <div class="flex justify-between text-muted">
                    <span>{{ $item->qty }} × {{ idr($item->price) }}</span><span>{{ idr($item->subtotal) }}</span>
                </div>
            @endforeach
        </div>
        <div class="flex justify-between font-semibold"><span>Total</span><span>{{ idr($preOrder->total) }}</span></div>
        <div class="flex justify-between"><span>Deposit{{ $depositMethod }}</span><span>{{ idr($preOrder->deposit) }}</span></div>
        <div class="flex justify-between"><span>Balance due</span><span>{{ idr($preOrder->total - $preOrder->deposit) }}</span></div>
        @if ($preOrder->note) <p class="mt-3">{{ $preOrder->note }}</p> @endif
    </div>
    <div class="grid grid-cols-2 gap-2 print:hidden">
        <x-button onclick="window.print()" class="print:border-black">Print</x-button>
        <x-button href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" rel="noopener" class="print:border-black">Share</x-button>
        @if ($preOrder->status === 'open')
            <x-button variant="primary" :href="route('cashier', ['pre_order' => $preOrder->id], absolute: false)" wire:navigate class="col-span-2">Edit</x-button>
        @endif
    </div>
</x-panel>
