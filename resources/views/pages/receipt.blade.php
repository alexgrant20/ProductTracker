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

<x-panel class="mx-auto max-w-md space-y-4">
    <x-page-header title="Receipt" class="print:hidden" />
    <div class="rounded-2xl bg-surface p-6 font-mono text-sm ring-1 ring-line print:shadow-none print:ring-0 print:text-black print:[&_*]:text-black">
        <div class="text-center">
            <div class="text-lg font-semibold">GraciaBakeHouse</div>
            <div class="text-xs text-muted">#{{ $sale->id }} · {{ $sale->sold_at->translatedFormat('d M Y H:i') }}</div>
            @if ($sale->customer)<div>{{ $sale->customer->name }}</div>@endif
            @if ($sale->note)<div class="text-xs text-muted">{{ $sale->note }}</div>@endif
        </div>
        <div class="my-3 border-t border-dashed border-line print:border-black"></div>
        @foreach ($sale->items as $item)
            <div class="mb-1">
                <div class="break-words">{{ $item->product_name }}</div>
                @if ($item->options)
                    <div class="break-words text-xs text-muted">{{ $item->options }}</div>
                @endif
                <div class="flex justify-between text-muted">
                    <span>{{ $item->qty }} × {{ number_format($item->price, 0) }}</span>
                    <span>{{ number_format($item->subtotal, 0) }}</span>
                </div>
            </div>
        @endforeach
        <div class="my-3 border-t border-dashed border-line print:border-black"></div>
        <div class="flex justify-between text-base font-semibold">
            <span>TOTAL</span><span>{{ idr($sale->total) }}</span>
        </div>
        @if ($sale->deposit > 0)
            <div class="flex justify-between text-muted"><span>Deposit ({{ $sale->deposit_method?->label() }})</span><span>{{ idr($sale->deposit) }}</span></div>
        @endif
        @if ($sale->settled_at)
            <div class="flex justify-between text-muted"><span>Paid @if ($sale->payment_method) ({{ $sale->payment_method->label() }}) @endif</span><span>{{ idr($sale->total - $sale->deposit) }}</span></div>
        @else
            <div class="flex justify-between text-wheat-ink"><strong>Balance due</strong><span>{{ idr($sale->balance_due) }}</span></div>
        @endif
        <div class="mt-4 text-center text-xs text-muted">Thank you</div>
    </div>

    <div class="grid grid-cols-2 gap-2 print:hidden" x-data="{ text: @js($shareText) }">
        <x-button onclick="window.print()" class="print:border-black">Print</x-button>
        <x-button x-on:click="navigator.share ? navigator.share({ text }).catch(() => {}) : window.open('https://wa.me/?text=' + encodeURIComponent(text))"
                class="print:border-black">Share</x-button>
        <x-button variant="primary" :href="route('cashier', absolute: false)" wire:navigate class="col-span-2">+ New sale</x-button>
    </div>
</x-panel>
