<?php

use App\Models\PreOrder;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component
{
    public string $period = '7';

    public string $from = '';

    public string $to = '';

    public function mount(): void
    {
        $this->setPeriod('7');
    }

    public function setPeriod(string $period): void
    {
        $this->period = $period;
        $start = match ($period) {
            'today' => today(),
            '30' => today()->subDays(29),
            'month' => today()->startOfMonth(),
            default => today()->subDays(6),
        };
        $this->from = $start->toDateString();
        $this->to = today()->toDateString();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'to'])) {
            $this->period = 'custom';
        }
    }

    public function with(): array
    {
        $open = PreOrder::where('status', 'open');
        $rightNow = [
            'depositsHeld' => (int) (clone $open)->sum('deposit'),
            'unpaid' => (int) Sale::unpaid()->sum(\Illuminate\Support\Facades\DB::raw('total - deposit')),
            'pickupsToday' => $open->whereDate('pickup_date', today())->count(),
        ];
        $chart = ['dates' => [], 'labels' => [], 'revenue' => [], 'profit' => []];
        $lowStock = ProductVariant::query()->join('products', 'products.id', '=', 'product_variants.product_id')
            ->select('product_variants.*')->addSelect('products.name as product_label')
            ->where('stock', '<=', config('app.low_stock'))->orderBy('stock')->limit(10)->get();
        $validator = validator(['from' => $this->from, 'to' => $this->to], [
            'from' => 'required|date',
            'to' => 'required|date|after_or_equal:from',
        ]);
        $dateErrors = $validator->errors();
        $this->setErrorBag($dateErrors);

        if ($dateErrors->isNotEmpty()) {
            return [...$rightNow, 'dateErrors' => $dateErrors, 'revenue' => 0, 'count' => 0, 'profit' => 0, 'chart' => $chart, 'top' => collect(), 'lowStock' => $lowStock];
        }

        $from = Carbon::parse($this->from)->startOfDay();
        $to = Carbon::parse($this->to)->endOfDay();

        $summary = Sale::whereBetween('sold_at', [$from, $to])
            ->selectRaw('COALESCE(SUM(total), 0) revenue, COUNT(*) count')->first();

        $items = fn () => SaleItem::join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereBetween('sales.sold_at', [$from, $to]);

        $daily = $items()
            ->selectRaw('DATE(sales.sold_at) d, SUM(sale_items.subtotal) revenue, SUM(sale_items.profit) profit')
            ->groupBy('d')->get()->keyBy('d');

        for ($d = $from->copy(); $d <= $to; $d->addDay()) {
            $key = $d->toDateString();
            $chart['dates'][] = $key;
            $chart['labels'][] = $d->translatedFormat('d M');
            $chart['revenue'][] = (int) ($daily[$key]->revenue ?? 0);
            $chart['profit'][] = (int) ($daily[$key]->profit ?? 0);
        }

        return [
            ...$rightNow,
            'dateErrors' => $dateErrors,
            'revenue' => (int) $summary->revenue,
            'count' => (int) $summary->count,
            'profit' => array_sum($chart['profit']),
            'chart' => $chart,
            'top' => $items()
                ->selectRaw('sale_items.product_name, SUM(sale_items.qty) qty, SUM(sale_items.subtotal) revenue')
                ->groupBy('sale_items.product_name')->orderByDesc('revenue')->limit(5)->get(),
            'lowStock' => $lowStock,
        ];
    }
};
?>

<x-panel class="space-y-5">
    <x-page-header title="Dashboard">
        <x-button :href="route('cashier', absolute: false)" wire:navigate icon="plus" variant="primary">New sale</x-button>
    </x-page-header>

    <section class="space-y-2">
        <h2 class="text-sm font-extrabold">Right now</h2>
        <div class="grid gap-3 sm:grid-cols-[1.2fr_1fr_1fr]">
            <x-stat label="Pickups today" :value="$pickupsToday.' orders'" icon="bag" tone="hero" :href="route('pre-orders', absolute: false)" />
            <x-stat label="Deposits held" :value="idr($depositsHeld)" icon="wallet" />
            <x-stat label="Unpaid" :value="idr($unpaid)" icon="clock" :href="route('sales', ['unpaid' => 1], absolute: false)" />
        </div>
    </section>

    <div class="flex flex-wrap items-center gap-2">
        @foreach (['today' => 'Today', '7' => '7 days', '30' => '30 days', 'month' => 'This month'] as $key => $label)
            <x-chip wire:click="setPeriod('{{ $key }}')" :active="$period === (string) $key">{{ $label }}</x-chip>
        @endforeach
        <div @class(['flex min-w-0 max-w-full items-center gap-1 rounded-full px-2 py-0.5 text-xs', 'bg-leaf' => $period === 'custom', 'bg-surface ring-1 ring-line' => $period !== 'custom'])>
            <x-input type="date" wire:model.live="from" class="!w-auto !rounded-full !bg-transparent !p-1.5 !text-xs !ring-0 focus:!ring-2" aria-label="Start date" />
            <span class="text-muted">–</span>
            <x-input type="date" wire:model.live="to" class="!w-auto !rounded-full !bg-transparent !p-1.5 !text-xs !ring-0 focus:!ring-2" aria-label="End date" />
        </div>
    </div>

    @if ($dateErrors->has('from')) <x-card role="alert" class="!bg-berry text-sm text-berry-ink">{{ $dateErrors->first('from') }}</x-card> @endif
    @if ($dateErrors->has('to')) <x-card role="alert" class="!bg-berry text-sm text-berry-ink">{{ $dateErrors->first('to') }}</x-card> @endif

    <div wire:loading.class="opacity-50" class="space-y-4 transition-opacity">
        <x-card class="grid grid-cols-2 !p-0 sm:grid-cols-4">
            @foreach ([
                ['Revenue', idr($revenue), 'text-ink'],
                ['Profit', idr($profit), $profit < 0 ? 'text-berry-ink' : 'text-moss'],
                ['Sales', number_format($count, 0), 'text-ink'],
                ['Average per sale', idr($count ? $revenue / $count : 0), 'text-ink'],
            ] as [$label, $value, $color])
                <div class="min-w-0 border-line p-4 [&:nth-child(2n)]:border-l [&:nth-child(n+3)]:border-t sm:[&:nth-child(n+2)]:border-l sm:[&:nth-child(n+3)]:border-t-0">
                    <div class="text-xs font-bold text-muted">{{ $label }}</div>
                    <div class="mt-1 text-lg font-extrabold tabular-nums [overflow-wrap:anywhere] xl:text-xl {{ $color }}">{{ $value }}</div>
                </div>
            @endforeach
        </x-card>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <x-card title="Daily revenue &amp; profit">
                <p class="mb-3 text-xs text-muted">Click a bar to see that day's sales</p>
                <div class="h-64" x-data="salesChart" data-chart="{{ json_encode($chart) }}">
                    <canvas wire:ignore></canvas>
                </div>
            </x-card>

            <div class="grid min-w-0 gap-4">
                <x-card title="Top products">
                    <div class="divide-y divide-line">
                        @forelse ($top as $i => $row)
                            <div class="flex items-center gap-2 py-2 text-sm">
                                <span class="grid size-7 shrink-0 place-items-center rounded-lg bg-sprout text-xs font-extrabold text-moss">{{ $i + 1 }}</span>
                                <span class="min-w-0 flex-1 font-bold [overflow-wrap:anywhere]">{{ $row->product_name }}</span>
                                <span class="text-xs text-muted tabular-nums">× {{ $row->qty }}</span>
                                <span class="text-right text-xs font-extrabold tabular-nums">{{ idr($row->revenue) }}</span>
                            </div>
                        @empty
                            <x-empty-state message="No sales in this period." />
                        @endforelse
                    </div>
                </x-card>

                <x-card>
                    <h2 class="font-extrabold">Low stock <span class="text-xs font-bold text-muted">(≤ {{ config('app.low_stock') }})</span></h2>
                    <div class="divide-y divide-line">
                        @forelse ($lowStock as $product)
                            <div class="flex flex-wrap items-center gap-2 py-2 text-sm">
                                <span class="min-w-0 flex-1 font-bold [overflow-wrap:anywhere]">{{ $product->label }}</span>
                                <x-stock-badge :stock="$product->stock">
                                    {{ $product->stock == 0 ? 'Out of stock' : 'Remaining '.$product->stock }}
                                </x-stock-badge>
                                <x-button :href="route('products', ['stock' => $product->id], absolute: false)" wire:navigate size="sm" variant="ghost" class="!text-moss">+ Stock</x-button>
                            </div>
                        @empty
                            <x-empty-state message="No products are low on stock." />
                        @endforelse
                    </div>
                </x-card>
            </div>
        </div>
    </div>
</x-panel>
