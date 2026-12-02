<?php

use App\Models\PreOrder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Pre-orders')] class extends Component
{
    public string $tab = 'open';

    #[Locked]
    public ?int $activeId = null;

    #[Locked]
    public string $dialog = '';

    public string $method = 'cash';

    public string $depositAction = 'refund';

    public function openDialog(int $id, string $dialog): void
    {
        abort_unless(in_array($dialog, ['pickup', 'cancel'], true), 404);
        $this->activeId = PreOrder::where('status', 'open')->findOrFail($id)->id;
        $this->dialog = $dialog;
        $this->reset('method', 'depositAction');
        $this->resetValidation();
    }

    public function closeDialog(): void
    {
        $this->reset('activeId', 'dialog');
        $this->resetValidation();
    }

    public function confirm(): void
    {
        $order = PreOrder::findOrFail($this->activeId);
        if ($this->dialog === 'pickup') {
            $sale = $order->pickUp($this->method === 'later' ? null : $this->method);
            $this->redirectRoute('sales.show', ['sale' => $sale], absolute: false, navigate: true);

            return;
        }

        abort_unless($this->dialog === 'cancel', 404);
        $this->validate(['depositAction' => 'required|in:refund,keep']);
        $order->cancel($this->depositAction === 'keep');
        $this->closeDialog();
        $this->tab = 'cancelled';
    }

    public function with(): array
    {
        $orders = PreOrder::with('items', 'customer')->where('status', $this->tab)->pickupOrder()->get();
        $groups = $orders->groupBy(function (PreOrder $order): string {
            return match (true) {
                $this->tab === 'open' && $order->pickup_date->lt(today()) => 'Overdue',
                $order->pickup_date->isToday() => 'Today',
                $order->pickup_date->isTomorrow() => 'Tomorrow',
                default => $order->pickup_date->format('d M Y'),
            };
        });

        return [
            'groups' => $groups,
            'active' => $this->activeId ? PreOrder::with('items', 'customer')->find($this->activeId) : null,
        ];
    }
};
?>

<x-panel class="space-y-4">
    <x-page-header title="Pre-orders">
        <x-button variant="primary" :href="route('cashier', ['mode' => 'pre-order'], absolute: false)" wire:navigate>New pre-order</x-button>
    </x-page-header>
    <div class="flex flex-wrap gap-2">
        @foreach (['open' => 'Open', 'picked_up' => 'Picked up', 'cancelled' => 'Cancelled'] as $value => $label)
            <x-chip wire:click="$set('tab', '{{ $value }}')" :active="$tab === $value">{{ $label }}</x-chip>
        @endforeach
    </div>

    <div wire:loading.class="opacity-50" class="space-y-4">
        @forelse ($groups as $heading => $orders)
            <section class="space-y-2">
                <h2 @class(['font-semibold', 'text-wheat-ink' => $heading === 'Overdue'])>{{ $heading }}</h2>
                @foreach ($orders as $order)
                    <x-card wire:key="order-{{ $order->id }}" class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0 space-y-2">
                            <x-pill :tone="match ($order->status) { 'open' => 'sprout', 'cancelled' => 'berry', default => 'neutral' }">{{ match ($order->status) { 'open' => 'Open', 'cancelled' => 'Cancelled', default => 'Picked up' } }}</x-pill>
                            <x-pre-order-summary :order="$order" />
                        </div>
                        <div class="flex flex-wrap gap-1">
                            @if ($order->status === 'open')
                                <x-button variant="primary" wire:click="openDialog({{ $order->id }}, 'pickup')">Pick up</x-button>
                                <x-button :href="route('cashier', ['pre_order' => $order->id], absolute: false)" wire:navigate>Edit</x-button>
                            @endif
                            <x-button :href="route('pre-orders.show', $order, absolute: false)" wire:navigate>Slip</x-button>
                            @if ($order->status === 'open')
                                <x-button variant="danger" wire:click="openDialog({{ $order->id }}, 'cancel')">Cancel</x-button>
                            @endif
                        </div>
                    </x-card>
                @endforeach
            </section>
        @empty
            <x-card><x-empty-state :message="match ($tab) { 'picked_up' => 'No picked-up pre-orders', 'cancelled' => 'No cancelled pre-orders', default => 'No open pre-orders' }" /></x-card>
        @endforelse
    </div>

    @if ($active)
        <x-shop-dialog close="closeDialog" action="confirm" :title="$dialog === 'pickup' ? 'Pick up pre-order' : 'Cancel pre-order'">
            <p class="text-sm">{{ $active->customer->name }} · Pre-order #{{ $active->id }}</p>
            @if ($dialog === 'pickup')
                @foreach ($active->items as $item)
                    <div class="flex justify-between gap-2 text-sm"><span>{{ $item->product_name }} ×{{ $item->qty }} at {{ idr($item->price) }}</span><span>{{ idr($item->subtotal) }}</span></div>
                    @error('stock.'.$item->product_variant_id)
                        <p class="text-sm text-berry-ink">{{ $message }} <a class="underline" href="{{ route('products', ['stock' => $item->product_variant_id], absolute: false) }}" wire:navigate>+ Stock</a></p>
                    @enderror
                @endforeach
                <p class="text-sm">Total {{ idr($active->total) }} · Deposit {{ idr($active->deposit) }}</p>
                <p class="font-semibold">Balance due {{ idr($active->total - $active->deposit) }}</p>
                @if ($active->total > $active->deposit)
                    <x-payment-methods field="method" :method="$method" />
                    <x-chip wire:click="$set('method', 'later')" :active="$method === 'later'">Pay later</x-chip>
                @endif
                @error('cart') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
            @elseif ($active->deposit > 0)
                <p class="font-semibold">Deposit {{ idr($active->deposit) }}</p>
                <label class="block text-sm"><input type="radio" class="size-4 accent-moss focus-visible:outline-moss" wire:model="depositAction" value="refund"> Refund deposit</label>
                <label class="block text-sm"><input type="radio" wire:model="depositAction" value="keep"> Keep deposit (counts as revenue today)</label>
                @error('depositAction') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
            @else
                <p class="text-sm">Cancel this pre-order?</p>
            @endif
            @error('preOrder') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
        </x-shop-dialog>
    @endif
</x-panel>
