<?php

use App\InteractsWithSettlement;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Customer')] class extends Component
{
    use InteractsWithSettlement;

    public Customer $customer;

    protected function salesForSettlement(): HasMany
    {
        return $this->customer->sales();
    }

    public function with(): array
    {
        $unpaid = $this->customer->sales()->unpaid()->oldest('sold_at')->get();

        return [
            'openOrders' => $this->customer->preOrders()->where('status', 'open')->pickupOrder()->with('items', 'customer')->get(),
            'unpaidSales' => $unpaid,
            'totalUnpaid' => $unpaid->sum('balance_due'),
            'recentSales' => $this->customer->sales()->latest('sold_at')->limit(10)->get(),
            'whatsapp' => preg_replace('/^0/', '62', preg_replace('/\D/', '', $this->customer->phone ?? '')),
        ];
    }
};
?>

<x-panel class="space-y-4">
    <x-page-header :title="$customer->name">
        <x-button :href="route('customers', absolute: false)" wire:navigate>Customers</x-button>
    </x-page-header>
    <x-card class="space-y-2 break-words">
        @if ($whatsapp)
            <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" aria-label="Message {{ $customer->name }} on WhatsApp" class="text-moss underline">{{ $customer->phone }}</a>
        @elseif ($customer->phone)
            <p>{{ $customer->phone }}</p>
        @endif
        <p class="font-extrabold">Total unpaid {{ idr($totalUnpaid) }}</p>
    </x-card>

    <x-card class="space-y-3">
        <h2 class="font-extrabold">Open pre-orders</h2>
        @forelse ($openOrders as $order)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-2">
                <div class="min-w-0 space-y-1">
                    <x-pill tone="sprout">Open</x-pill>
                    <x-pre-order-summary :order="$order" />
                </div>
                <x-button :href="route('pre-orders.show', $order, absolute: false)" wire:navigate>Slip</x-button>
            </div>
        @empty
            <x-empty-state message="No open pre-orders." />
        @endforelse
    </x-card>

    @foreach (['Unpaid sales' => $unpaidSales, 'Recent sales' => $recentSales] as $heading => $sales)
        <x-card class="space-y-3" wire:key="{{ $heading }}">
            <h2 class="font-extrabold">{{ $heading }}</h2>
            @forelse ($sales as $sale)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-2">
                    <p class="text-sm">{{ $sale->sold_at->format('d M Y H:i') }} · {{ idr($sale->total) }}
                        @if ($sale->settled_at === null)<x-pill tone="berry">Unpaid · {{ idr($sale->balance_due) }} due</x-pill>@endif
                    </p>
                    <div class="flex gap-1">
                        @if ($heading === 'Unpaid sales')
                            <x-button variant="primary" wire:click="openSettlement({{ $sale->id }})">Settle</x-button>
                        @endif
                        <x-button :href="route('sales.show', $sale, absolute: false)" wire:navigate>Receipt</x-button>
                    </div>
                </div>
            @empty
                <x-empty-state :message="'No '.strtolower($heading).'.'" />
            @endforelse
        </x-card>
    @endforeach

    <x-settlement-dialog :sale="$this->settlementSale()" :method="$settlementMethod" />
</x-panel>
