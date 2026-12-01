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

<div class="space-y-4">
    <a href="{{ route('customers', absolute: false) }}" wire:navigate class="text-sm text-emerald-700 underline">Customers</a>
    <header class="card space-y-1">
        <h1 class="text-2xl font-bold">{{ $customer->name }}</h1>
        @if ($whatsapp)
            <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" aria-label="Message {{ $customer->name }} on WhatsApp" class="text-emerald-700 underline">{{ $customer->phone }}</a>
        @elseif ($customer->phone)
            <p>{{ $customer->phone }}</p>
        @endif
        <p class="font-semibold">Total unpaid {{ idr($totalUnpaid) }}</p>
    </header>

    <section class="card space-y-3">
        <h2 class="font-semibold">Open pre-orders</h2>
        @forelse ($openOrders as $order)
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-2">
                <x-pre-order-summary :order="$order" />
                <a href="{{ route('pre-orders.show', $order, absolute: false) }}" wire:navigate class="btn border border-slate-200">Slip</a>
            </div>
        @empty
            <p class="text-sm text-slate-600">No open pre-orders.</p>
        @endforelse
    </section>

    @foreach (['Unpaid sales' => $unpaidSales, 'Recent sales' => $recentSales] as $heading => $sales)
        <section class="card space-y-3" wire:key="{{ $heading }}">
            <h2 class="font-semibold">{{ $heading }}</h2>
            @forelse ($sales as $sale)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-2">
                    <p class="text-sm">{{ $sale->sold_at->format('d M Y H:i') }} · {{ idr($sale->total) }}
                        @if ($sale->settled_at === null)<strong class="text-amber-800"> · {{ idr($sale->balance_due) }} due</strong>@endif
                    </p>
                    <div class="flex gap-1">
                        @if ($heading === 'Unpaid sales')
                            <button wire:click="openSettlement({{ $sale->id }})" class="btn bg-emerald-700 text-white">Settle</button>
                        @endif
                        <a href="{{ route('sales.show', $sale, absolute: false) }}" wire:navigate class="btn border border-slate-200">Receipt</a>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-600">No {{ strtolower($heading) }}.</p>
            @endforelse
        </section>
    @endforeach

    <x-settlement-dialog :sale="$this->settlementSale()" :method="$settlementMethod" />
</div>
