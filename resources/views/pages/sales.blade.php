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

<x-panel class="space-y-4">
    <x-page-header title="History" />

    <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="unpaid" class="size-4 accent-moss focus-visible:outline-moss"> Unpaid only</label>

    <x-card class="flex flex-wrap items-center justify-between gap-3">
        @unless ($unpaid)
        <div class="flex items-center gap-2">
            <x-button wire:click="shift(-1)"  aria-label="Previous day">‹</x-button>
            <x-input type="date" wire:model.live="date" class="!w-auto" aria-label="Sale date" />
            <x-button wire:click="shift(1)"  aria-label="Next day">›</x-button>
        </div>
        @endunless
        <div class="text-right">
            @if ($unpaid)<p class="text-xs text-muted">Total due</p>@endif
            <div class="text-xs text-muted">@if ($day) {{ $day->translatedFormat('l, d F Y') }} · @endif {{ $sales->count() }} {{ Str::plural('sale', $sales->count()) }}</div>
            <div class="text-xl font-bold text-moss tabular-nums">{{ idr($sales->sum($unpaid ? 'balance_due' : 'total')) }}</div>
        </div>
    </x-card>

    @if ($dateErrors->has('date')) <x-card role="alert" class="!bg-berry text-sm text-berry-ink">{{ $dateErrors->first('date') }}</x-card> @endif

    @if ($status)
        <x-card role="status" class="!bg-sprout text-sm text-sprout-ink">{{ $status }}</x-card>
    @endif

    <x-card class="divide-y divide-line !p-0" wire:loading.class="opacity-50">
        @forelse ($sales as $sale)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 p-4" wire:key="s-{{ $sale->id }}">
                <div class="text-sm font-extrabold tabular-nums">{{ $sale->sold_at->format($unpaid ? 'd M H:i' : 'H:i') }}</div>
                <div class="min-w-0 flex-1">
                    @foreach ($sale->items as $item)
                        <div class="break-words text-sm">{{ $item->product_name }} ×{{ $item->qty }}</div>
                        @if ($item->options)<div class="break-words text-xs text-muted">{{ $item->options }}</div>@endif
                    @endforeach
                    <div class="text-xs text-muted">
                        @if ($sale->customer)<span class="text-muted">{{ $sale->customer->name }}</span>@endif
                        @if ($sale->settled_at === null)
                            <x-pill tone="berry">Unpaid · {{ idr($sale->balance_due) }} due</x-pill>
                        @else
                            <x-pill>{{ $sale->payment_method?->label() ?? 'Paid' }}</x-pill>
                        @endif
                        {{ $sale->note }}
                    </div>
                </div>
                <div class="font-extrabold tabular-nums">{{ idr($sale->total) }}</div>
                <div class="flex flex-wrap gap-1">
                    @if ($sale->settled_at === null)
                        <x-button variant="primary" size="sm" wire:click="openSettlement({{ $sale->id }})">Settle</x-button>
                    @endif
                    <x-button size="sm" :href="route('sales.show', ['sale' => $sale], absolute: false)" wire:navigate>Receipt</x-button>
                    <x-button variant="danger" size="sm" wire:click="delete({{ $sale->id }})" wire:confirm="Delete this sale and restore its stock?">Delete</x-button>
                </div>
            </div>
        @empty
            <x-empty-state :message="$unpaid ? 'No unpaid sales.' : 'No sales on this date.'" />
        @endforelse
    </x-card>
    <x-settlement-dialog :sale="$this->settlementSale()" :method="$settlementMethod" />
</x-panel>
