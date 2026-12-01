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

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold">Dashboard</h1>
        <a href="{{ route('cashier', absolute: false) }}" wire:navigate class="btn bg-emerald-700 text-white hover:bg-emerald-800">+ New sale</a>
    </div>

    <section class="space-y-2">
        <h2 class="font-semibold">Right now</h2>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
            <div class="card"><div class="text-sm text-slate-600">Deposits held</div><strong>{{ idr($depositsHeld) }}</strong></div>
            <a class="card hover:ring-1 hover:ring-emerald-600" href="{{ route('sales', ['unpaid' => 1], absolute: false) }}" wire:navigate>
                <div class="text-sm text-slate-600">Unpaid</div><strong>{{ idr($unpaid) }}</strong>
            </a>
            <a class="card hover:ring-1 hover:ring-emerald-600" href="{{ route('pre-orders', absolute: false) }}" wire:navigate>
                <div class="text-sm text-slate-600">Pickups today</div><strong>{{ $pickupsToday }}</strong>
            </a>
        </div>
    </section>

    {{-- period filter --}}
    <div class="flex flex-wrap items-center gap-2">
        @foreach (['today' => 'Today', '7' => '7 days', '30' => '30 days', 'month' => 'This month'] as $key => $label)
            <button wire:click="setPeriod('{{ $key }}')" @class(['chip', 'chip-on' => $period === (string) $key])>{{ $label }}</button>
        @endforeach
        <div @class(['flex items-center gap-1 rounded-full border bg-white px-2 py-0.5 text-sm', 'border-emerald-600' => $period === 'custom', 'border-slate-300' => $period !== 'custom'])>
            <input type="date" wire:model.live="from" class="bg-transparent outline-none" aria-label="Start date">
            <span class="text-slate-400">–</span>
            <input type="date" wire:model.live="to" class="bg-transparent outline-none" aria-label="End date">
        </div>
    </div>

    @if ($dateErrors->has('from')) <p class="text-sm text-rose-600">{{ $dateErrors->first('from') }}</p> @endif
    @if ($dateErrors->has('to')) <p class="text-sm text-rose-600">{{ $dateErrors->first('to') }}</p> @endif

    <div wire:loading.class="opacity-50" class="space-y-4 transition-opacity">
        {{-- summary cards --}}
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ([
                ['Revenue', idr($revenue), 'text-emerald-700'],
                ['Profit', idr($profit), $profit < 0 ? 'text-rose-600' : 'text-amber-600'],
                ['Sales', number_format($count, 0), 'text-slate-800'],
                ['Average per sale', idr($count ? $revenue / $count : 0), 'text-slate-800'],
            ] as [$label, $value, $color])
                <div class="card">
                    <div class="text-xs text-slate-500 sm:text-sm">{{ $label }}</div>
                    <div class="mt-1 truncate text-lg font-bold tabular-nums sm:text-2xl {{ $color }}">{{ $value }}</div>
                </div>
            @endforeach
        </div>

        {{-- daily chart --}}
        <div class="card">
            <div class="mb-2 flex items-center justify-between">
                <h2 class="font-semibold">Daily revenue &amp; profit</h2>
                <span class="hidden text-xs text-slate-400 sm:inline">Click a bar to view sales for that day</span>
            </div>
            <div class="h-64" x-data="salesChart" data-chart="{{ json_encode($chart) }}">
                <canvas wire:ignore></canvas>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="card">
                <h2 class="mb-3 font-semibold">Top products</h2>
                @forelse ($top as $i => $row)
                    <div class="mb-3 last:mb-0">
                        <div class="flex justify-between gap-2 text-sm">
                            <span class="truncate"><span class="text-slate-400">{{ $i + 1 }}.</span> {{ $row->product_name }} <span class="text-slate-400">× {{ $row->qty }}</span></span>
                            <span class="font-medium tabular-nums">{{ idr($row->revenue) }}</span>
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-slate-100">
                            <div class="h-1.5 rounded-full bg-emerald-500" style="width: {{ $top[0]->revenue ? $row->revenue / $top[0]->revenue * 100 : 0 }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-400">No sales in this period.</p>
                @endforelse
            </div>

            <div class="card">
                <h2 class="mb-3 font-semibold">Low stock <span class="text-sm font-normal text-slate-400">(≤ {{ config('app.low_stock') }})</span></h2>
                @forelse ($lowStock as $product)
                    <div class="flex items-center justify-between border-b border-slate-100 py-2 text-sm last:border-0">
                        <span class="truncate">{{ $product->label }}</span>
                        <span class="flex items-center gap-3">
                            <x-stock-badge :stock="$product->stock">
                                {{ $product->stock == 0 ? 'Out of stock' : 'Remaining '.$product->stock }}
                            </x-stock-badge>
                            <a href="{{ route('products', ['stock' => $product->id], absolute: false) }}" wire:navigate class="text-emerald-700 hover:underline">+ Stock</a>
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-slate-400">No products are low on stock.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
