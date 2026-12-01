<?php

use App\InteractsWithSettlement;
use App\Models\Sale;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('History')] class extends Component
{
    use InteractsWithSettlement;

    #[Url]
    public bool $unpaid = false;

    #[Url]
    public string $date = '';

    public string $status = '';

    public function hydrate(): void
    {
        $this->status = '';
    }

    public function mount(): void
    {
        $this->date = $this->date === '' ? today()->toDateString() : $this->date;
    }

    public function shift(int $days): void
    {
        $this->validate(['date' => 'required|date']);
        $this->date = Carbon::parse($this->date)->addDays($days)->toDateString();
    }

    public function delete(int $id): void
    {
        Sale::with('items')->findOrFail($id)->cancel();
        $this->status = 'Sale deleted and stock restored.';
    }

    public function with(): array
    {
        if ($this->unpaid) {
            return [
                'dateErrors' => new \Illuminate\Support\MessageBag,
                'sales' => Sale::unpaid()->with('items', 'customer')->oldest('sold_at')->orderBy('id')->get(),
                'day' => null,
            ];
        }

        $validator = validator(['date' => $this->date], ['date' => 'required|date']);
        $dateErrors = $validator->errors();
        $this->resetValidation('date');
        if ($dateErrors->has('date')) {
            $this->addError('date', $dateErrors->first('date'));
        }

        if ($dateErrors->isNotEmpty()) {
            return ['dateErrors' => $dateErrors, 'sales' => collect(), 'day' => null];
        }

        $day = Carbon::parse($this->date)->startOfDay();
        $sales = Sale::with('items', 'customer')
            ->whereBetween('sold_at', [$day, $day->copy()->endOfDay()])
            ->orderByDesc('sold_at')->get();

        return ['dateErrors' => $dateErrors, 'sales' => $sales, 'day' => $day];
    }
};
?>

<div class="space-y-4">
    <h1 class="text-2xl font-bold">History</h1>

    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="unpaid"> Unpaid only</label>

    <div class="card flex flex-wrap items-center justify-between gap-3">
        @unless ($unpaid)
        <div class="flex items-center gap-2">
            <button wire:click="shift(-1)" class="btn border border-slate-200" aria-label="Previous day">‹</button>
            <input type="date" wire:model.live="date" class="field w-auto">
            <button wire:click="shift(1)" class="btn border border-slate-200" aria-label="Next day">›</button>
        </div>
        @endunless
        <div class="text-right">
            @if ($unpaid)<p class="text-xs text-slate-600">Total due</p>@endif
            <div class="text-xs text-slate-500">@if ($day) {{ $day->translatedFormat('l, d F Y') }} · @endif {{ $sales->count() }} {{ Str::plural('sale', $sales->count()) }}</div>
            <div class="text-xl font-bold text-emerald-700 tabular-nums">{{ idr($sales->sum($unpaid ? 'balance_due' : 'total')) }}</div>
        </div>
    </div>

    @if ($dateErrors->has('date')) <p class="text-sm text-rose-600">{{ $dateErrors->first('date') }}</p> @endif

    @if ($status)
        <p class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ $status }}</p>
    @endif

    <div class="card divide-y divide-slate-100 p-0" wire:loading.class="opacity-50">
        @forelse ($sales as $sale)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 p-4" wire:key="s-{{ $sale->id }}">
                <div class="text-sm font-semibold tabular-nums">{{ $sale->sold_at->format($unpaid ? 'd M H:i' : 'H:i') }}</div>
                <div class="min-w-0 flex-1">
                    @foreach ($sale->items as $item)
                        <div class="break-words text-sm">{{ $item->product_name }} ×{{ $item->qty }}</div>
                        @if ($item->options)<div class="break-words text-xs text-slate-500">{{ $item->options }}</div>@endif
                    @endforeach
                    <div class="text-xs text-slate-400">
                        @if ($sale->customer)<span class="text-slate-700">{{ $sale->customer->name }}</span>@endif
                        @if ($sale->settled_at === null)
                            <span class="rounded bg-amber-50 px-1.5 py-0.5 text-amber-800">Unpaid · {{ idr($sale->balance_due) }} due</span>
                        @else
                            <span class="rounded bg-slate-100 px-1.5 py-0.5 text-slate-600">{{ $sale->payment_method?->label() ?? 'Paid' }}</span>
                        @endif
                        {{ $sale->note }}
                    </div>
                </div>
                <div class="font-semibold tabular-nums">{{ idr($sale->total) }}</div>
                <div class="flex flex-wrap gap-1">
                    @if ($sale->settled_at === null)
                        <button wire:click="openSettlement({{ $sale->id }})" class="btn bg-emerald-700 py-1 text-white">Settle</button>
                    @endif
                    <a href="{{ route('sales.show', ['sale' => $sale], absolute: false) }}" wire:navigate class="btn border border-slate-200 py-1">Receipt</a>
                    <button wire:click="delete({{ $sale->id }})" wire:confirm="Delete this sale and restore its stock?"
                            class="btn py-1 text-rose-600 hover:bg-rose-50">Delete</button>
                </div>
            </div>
        @empty
            <p class="p-8 text-center text-sm text-slate-400">{{ $unpaid ? 'No unpaid sales.' : 'No sales on this date.' }}</p>
        @endforelse
    </div>
    <x-settlement-dialog :sale="$this->settlementSale()" :method="$settlementMethod" />
</div>
