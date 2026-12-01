<?php

use App\Models\Sale;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Receipt')] class extends Component
{
    public Sale $sale;

    public function mount(Sale $sale): void
    {
        $this->sale = $sale->load('items', 'customer');
    }

    public function with(): array
    {
        $lines = $this->sale->items->map(fn ($i) => "{$i->product_name}".($i->options ? " ({$i->options})" : '')." x{$i->qty} = ".idr($i->subtotal));
        $text = "Receipt GraciaBakeHouse #{$this->sale->id}\n{$this->sale->sold_at->translatedFormat('d M Y H:i')}\n\n"
            .$lines->join("\n")."\n\nTOTAL ".idr($this->sale->total)
            .($this->sale->customer ? "\nCustomer ".$this->sale->customer->name : '')
            .($this->sale->deposit > 0 ? "\nDeposit (".$this->sale->deposit_method?->label().') '.idr($this->sale->deposit) : '')
            .($this->sale->settled_at ? "\nPaid".($this->sale->payment_method ? ' ('.$this->sale->payment_method->label().')' : '') : "\nBalance due ".idr($this->sale->balance_due));

        return ['shareText' => $text];
    }
};
?>

<div class="mx-auto max-w-sm space-y-4">
    <div class="rounded-xl bg-white p-6 font-mono text-sm shadow-sm print:shadow-none">
        <div class="text-center">
            <div class="text-lg font-bold">GraciaBakeHouse</div>
            <div class="text-xs text-slate-500">#{{ $sale->id }} · {{ $sale->sold_at->translatedFormat('d M Y H:i') }}</div>
            @if ($sale->customer)<div>{{ $sale->customer->name }}</div>@endif
            @if ($sale->note)<div class="text-xs text-slate-500">{{ $sale->note }}</div>@endif
        </div>
        <div class="my-3 border-t border-dashed border-slate-300"></div>
        @foreach ($sale->items as $item)
            <div class="mb-1">
                <div class="break-words">{{ $item->product_name }}</div>
                @if ($item->options)
                    <div class="break-words text-xs text-slate-500">{{ $item->options }}</div>
                @endif
                <div class="flex justify-between text-slate-600">
                    <span>{{ $item->qty }} × {{ number_format($item->price, 0) }}</span>
                    <span>{{ number_format($item->subtotal, 0) }}</span>
                </div>
            </div>
        @endforeach
        <div class="my-3 border-t border-dashed border-slate-300"></div>
        <div class="flex justify-between text-base font-bold">
            <span>TOTAL</span><span>{{ idr($sale->total) }}</span>
        </div>
        @if ($sale->deposit > 0)
            <div class="flex justify-between text-slate-600"><span>Deposit ({{ $sale->deposit_method?->label() }})</span><span>{{ idr($sale->deposit) }}</span></div>
        @endif
        @if ($sale->settled_at)
            <div class="flex justify-between text-slate-600"><span>Paid @if ($sale->payment_method) ({{ $sale->payment_method->label() }}) @endif</span><span>{{ idr($sale->total - $sale->deposit) }}</span></div>
        @else
            <div class="flex justify-between text-amber-800"><strong>Balance due</strong><span>{{ idr($sale->balance_due) }}</span></div>
        @endif
        <div class="mt-4 text-center text-xs text-slate-400">Thank you</div>
    </div>

    <div class="grid grid-cols-2 gap-2 print:hidden" x-data="{ text: @js($shareText) }">
        <button onclick="window.print()" class="btn border border-slate-300 bg-white">Print</button>
        <button x-on:click="navigator.share ? navigator.share({ text }).catch(() => {}) : window.open('https://wa.me/?text=' + encodeURIComponent(text))"
                class="btn border border-slate-300 bg-white">Share</button>
        <a href="{{ route('cashier', absolute: false) }}" wire:navigate class="btn col-span-2 bg-emerald-700 text-white hover:bg-emerald-800">+ New sale</a>
    </div>
</div>
