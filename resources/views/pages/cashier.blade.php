<?php

use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\PreOrder;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Cashier')] class extends Component
{
    public string $search = '';

    public string $category = '';

    #[Locked]
    public array $cart = [];

    #[Locked]
    public ?int $pickerProductId = null;

    public ?int $pickerVariantId = null;

    public array $pickerOptions = [];

    public int $pickerQty = 1;

    public string $soldAt = '';

    public string $method = PaymentMethod::Cash->value;

    public string $note = '';

    #[Url]
    public string $mode = 'sale';

    #[Locked]
    public ?int $editPreOrderId = null;

    public bool $payLater = false;

    public ?int $customerId = null;

    public string $customerSearch = '';

    public bool $newCustomer = false;

    public string $customerPhone = '';

    public string $pickupDate = '';

    public string $pickupTime = '';

    public string $deposit = '0';

    public string $depositMethod = '';

    public function mount(): void
    {
        $this->soldAt = now()->format('Y-m-d\TH:i');
        $this->pickupDate = today()->toDateString();

        if (request()->filled('pre_order')) {
            $order = PreOrder::where('status', 'open')->findOrFail(request()->integer('pre_order'));
            $this->editPreOrderId = $order->id;
            $this->mode = 'pre-order';
            $this->pickupDate = $order->pickup_date->toDateString();
            $this->pickupTime = substr($order->pickup_time ?? '', 0, 5);
            $this->note = $order->note ?? '';
            $this->cart = $order->items->mapWithKeys(fn ($item) => [
                ProductVariant::lineKey($item->product_variant_id ?? -$item->id, $item->option_ids) => [
                    'variant_id' => $item->product_variant_id ?? -$item->id, 'option_ids' => $item->option_ids, 'qty' => $item->qty,
                ],
            ])->all();
        }
    }

    public function add(int $id): void
    {
        $product = Product::with('variants', 'optionGroups.options')->findOrFail($id);
        if ($product->variants->count() === 1 && $product->optionGroups->isEmpty()) {
            $this->addLine($product->variants->first(), [], 1);

            return;
        }
        $this->pickerProductId = $id;
        $this->pickerVariantId = ($this->mode === 'pre-order' ? $product->variants->first() : $product->variants->firstWhere('stock', '>', 0))?->id;
        $this->pickerOptions = $product->optionGroups->mapWithKeys(fn ($group) => [
            $group->id => $group->options->firstWhere('is_default', true)?->id,
        ])->all();
        $this->pickerQty = 1;
    }

    public function addPicked(): void
    {
        $this->validate([
            'pickerVariantId' => 'required|integer',
            'pickerQty' => 'required|integer|min:1|max:100000',
            'pickerOptions.*' => 'required|integer|min:1',
        ]);
        $variant = ProductVariant::with('product.optionGroups.options')
            ->where('product_id', $this->pickerProductId)->find($this->pickerVariantId)
            ?? throw ValidationException::withMessages(['cart' => 'This size is unavailable.']);
        if ($this->addLine($variant, array_values($this->pickerOptions), $this->pickerQty)) {
            $this->closePicker();
        }
    }

    public function closePicker(): void
    {
        $this->reset('pickerProductId', 'pickerVariantId', 'pickerOptions', 'pickerQty');
    }

    private function addLine(ProductVariant $variant, array $options, int $qty): bool
    {
        $line = $variant->line($options, $qty);
        $key = ProductVariant::lineKey($variant->id, $line['option_ids']);
        $used = collect($this->cart)->where('variant_id', $variant->id)->sum('qty');
        $lineQty = ($this->cart[$key]['qty'] ?? 0) + $qty;
        if ($lineQty > 100000) {
            $this->addError('cart', 'Quantity must be between 1 and 100,000.');

            return false;
        }
        if ($this->mode !== 'pre-order' && ! $this->editPreOrderId && $used + $qty > $variant->stock) {
            $this->addError('cart', "Insufficient stock for {$variant->label}.");

            return false;
        }
        $this->resetErrorBag('cart');
        $this->cart[$key] = [
            'variant_id' => $variant->id, 'option_ids' => $line['option_ids'],
            'qty' => $lineQty,
        ];

        return true;
    }

    public function increase(string $key): void
    {
        $line = $this->cart[$key] ?? null;
        if ($line && ($variant = ProductVariant::with('product.optionGroups.options')->find($line['variant_id']))) {
            $this->addLine($variant, $line['option_ids'], 1);
        }
    }

    public function setQuantity(string $key, mixed $value): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }

        $qty = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($qty === false) {
            $this->addError('cart', 'Quantity must be between 1 and 100,000.');

            return;
        }

        $line = $this->cart[$key];
        if ($qty > $line['qty'] && ($variant = ProductVariant::with('product.optionGroups.options')->find($line['variant_id']))) {
            $this->addLine($variant, $line['option_ids'], $qty - $line['qty']);

            return;
        }
        $this->resetErrorBag('cart');
        $this->cart[$key]['qty'] = $qty;
    }

    public function decrease(string $key): void
    {
        if (isset($this->cart[$key]) && --$this->cart[$key]['qty'] < 1) {
            $this->remove($key);
        }
    }

    public function remove(string $key): void
    {
        unset($this->cart[$key]);
    }

    public function updatedCustomerSearch(): void
    {
        $this->reset('customerId', 'newCustomer', 'customerPhone');
    }

    public function selectCustomer(int $id): void
    {
        $customer = Customer::findOrFail($id);
        $this->customerId = $customer->id;
        $this->customerSearch = $customer->name;
        $this->reset('newCustomer', 'customerPhone');
    }

    public function addCustomer(): void
    {
        $this->customerSearch = trim($this->customerSearch);
        $this->validate(['customerSearch' => 'required|string|max:255']);
        $this->customerId = null;
        $this->newCustomer = true;
    }

    public function save(): void
    {
        $preOrder = $this->editPreOrderId || $this->mode === 'pre-order';
        $rules = [
            ...ProductVariant::cartRules(),
            'note' => 'nullable|string|max:255',
        ];
        if ($preOrder) {
            $rules['pickupDate'] = $this->editPreOrderId ? 'required|date_format:Y-m-d' : 'required|date_format:Y-m-d|after_or_equal:today';
            $rules['pickupTime'] = 'nullable|date_format:H:i';
            if (! $this->editPreOrderId) {
                $rules['deposit'] = 'required|integer|min:0';
                $rules['depositMethod'] = [$this->deposit > 0 ? 'required' : 'nullable', Rule::enum(PaymentMethod::class)];
            }
        } else {
            $rules['soldAt'] = 'required|date|before_or_equal:now';
            if (! $this->payLater) {
                $rules['method'] = ['required', Rule::enum(PaymentMethod::class)];
            }
        }

        if (! $this->editPreOrderId) {
            if ($this->newCustomer) {
                $this->customerSearch = trim($this->customerSearch);
                $rules['customerSearch'] = 'required|string|max:255';
                $rules['customerPhone'] = 'nullable|string|max:255';
            } else {
                $rules['customerId'] = [$preOrder || $this->payLater ? 'required' : 'nullable', 'exists:customers,id'];
            }
        }
        $this->validate($rules, ['soldAt.before_or_equal' => 'The sale date cannot be in the future.']);

        if ($this->editPreOrderId) {
            $order = PreOrder::findOrFail($this->editPreOrderId);
            $order->revise($this->cart, $this->pickupDate, $this->pickupTime ?: null, $this->note ?: null);
        } else {
            $record = DB::transaction(function () use ($preOrder) {
                $customerId = $this->newCustomer
                    ? Customer::create(['name' => trim($this->customerSearch), 'phone' => trim($this->customerPhone) ?: null])->id
                    : $this->customerId;

                return $preOrder
                    ? PreOrder::place($customerId, $this->cart, $this->pickupDate, $this->pickupTime ?: null, $this->note ?: null, (int) $this->deposit, $this->depositMethod ?: null)
                    : Sale::checkout($this->cart, $this->soldAt, $this->payLater ? null : $this->method, $this->note ?: null, $customerId);
            }, 3);

            if ($record instanceof Sale) {
                $this->redirectRoute('sales.show', ['sale' => $record], absolute: false, navigate: true);

                return;
            }
            $order = $record;
        }

        $this->redirectRoute('pre-orders.show', ['preOrder' => $order], absolute: false, navigate: true);
    }

    public function with(): array
    {
        $editing = $this->editPreOrderId ? PreOrder::with('items', 'customer')->find($this->editPreOrderId) : null;
        $locked = $editing?->items->keyBy(fn ($item) => ProductVariant::lineKey($item->product_variant_id ?? -$item->id, $item->option_ids)) ?? collect();
        $variants = ProductVariant::with('product.optionGroups.options')->findMany(array_column($this->cart, 'variant_id'))->keyBy('id');
        $inCart = [];
        $total = 0;
        foreach ($this->cart as $key => $entry) {
            $line = $locked->get($key)?->only('product_name', 'options', 'price');
            if ($line === null) {
                try {
                    $line = $variants->get($entry['variant_id'])?->line($entry['option_ids'], $entry['qty']);
                } catch (ValidationException) {
                    $line = null;
                }
            }
            $inCart[$key] = $line;
            $total += ($line['price'] ?? 0) * $entry['qty'];
        }

        $picker = Product::with('variants', 'optionGroups.options')->find($this->pickerProductId);
        $pickedVariant = $picker?->variants->firstWhere('id', $this->pickerVariantId);
        $pickerPrice = null;
        if ($pickedVariant) {
            try {
                $pickedVariant->setRelation('product', $picker);
                $pickerPrice = $pickedVariant->line(array_values($this->pickerOptions), $this->pickerQty)['price'];
            } catch (ValidationException) {
                // The catalog may have changed while the picker was open.
            }
        }

        return [
            'products' => Product::with('variants', 'optionGroups')->filter($this->search, $this->category)->orderBy('name')->get(),
            'categories' => Product::categories(),
            'inCart' => $inCart,
            'total' => $total,
            'picker' => $picker,
            'pickerPrice' => $pickerPrice,
            'editing' => $editing,
            'preOrderMode' => $editing || $this->mode === 'pre-order',
            'customerMatches' => trim($this->customerSearch) !== '' && ! $this->customerId && ! $this->newCustomer
                ? Customer::matching($this->customerSearch)->orderBy('name')->limit(5)->get() : collect(),
        ];
    }
};
?>

<div class="grid gap-4 pb-16 lg:grid-cols-[1fr_380px] lg:items-start lg:pb-0">
    {{-- product picker --}}
    <section class="min-w-0 space-y-3">
        <h1 class="text-2xl font-bold">{{ $editing ? 'Edit pre-order #'.$editing->id : 'Cashier' }}</h1>
        @unless ($editing)
            <div class="flex gap-2" aria-label="Cashier mode">
                @foreach (['sale' => 'Sale', 'pre-order' => 'Pre-order'] as $value => $label)
                    <button type="button" wire:click="$set('mode', '{{ $value }}')" @class(['chip', 'chip-on' => $mode === $value])>{{ $label }}</button>
                @endforeach
            </div>
        @endunless
        <input wire:model.live.debounce.250ms="search" type="search" placeholder="Search products…" class="field">
        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
            <button wire:click="$set('category', '')" @class(['chip', 'chip-on' => $category === ''])>All</button>
            @foreach ($categories as $cat)
                <button wire:click="$set('category', @js($cat))" @class(['chip', 'chip-on' => $category === $cat])>{{ $cat }}</button>
            @endforeach
        </div>

        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
            @forelse ($products as $product)
                @php
                    $qty = collect($cart)->whereIn('variant_id', $product->variants->modelKeys())->sum('qty');
                    $stock = $product->variants->sum('stock');
                    $minimumPrice = $product->variants->min('price');
                @endphp
                <button wire:click="add({{ $product->id }})" wire:key="p-{{ $product->id }}" @disabled(! $preOrderMode && $stock === 0)
                        @class(['relative rounded-xl border bg-white p-3 text-left transition active:scale-95 disabled:cursor-not-allowed disabled:opacity-40',
                                'border-emerald-500 ring-2 ring-emerald-500/20' => $qty, 'border-slate-200 hover:border-emerald-400' => ! $qty])>
                    @if ($qty)
                        <span class="absolute -top-2 -right-2 grid size-6 place-items-center rounded-full bg-emerald-700 text-xs font-bold text-white">{{ $qty }}</span>
                    @endif
                    <div class="truncate font-medium">{{ $product->name }}</div>
                    <div class="text-sm font-semibold text-emerald-700 tabular-nums">{{ $minimumPrice !== $product->variants->max('price') ? 'from ' : '' }}{{ idr($minimumPrice) }}</div>
                    <div class="text-xs text-slate-400">{{ $stock ? 'Stock '.$stock : 'Out of stock' }}</div>
                </button>
            @empty
                <p class="col-span-full py-8 text-center text-sm text-slate-400">
                    Product not found. <a href="{{ route('products', absolute: false) }}" wire:navigate class="text-emerald-700 underline">Add a product</a>
                </p>
            @endforelse
        </div>
    </section>

    {{-- cart --}}
    <form id="cart" wire:submit="save" class="card space-y-3 lg:sticky lg:top-8">
        <h2 class="font-semibold">Cart</h2>
        @error('cart') <p class="rounded-lg bg-rose-50 p-2 text-sm text-rose-700">{{ $message }}</p> @enderror

        <div class="divide-y divide-slate-100">
            @forelse ($cart as $id => $entry)
                <div class="flex items-center gap-2 py-2" wire:key="c-{{ $id }}">
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-medium">{{ $inCart[$id]['product_name'] ?? 'Product (deleted)' }}</div>
                        @if ($inCart[$id]['options'] ?? null)
                            <div class="break-words text-xs text-slate-500">{{ $inCart[$id]['options'] }}</div>
                        @endif
                        <div class="text-xs text-slate-500 tabular-nums">{{ idr(($inCart[$id]['price'] ?? 0) * $entry['qty']) }}</div>
                    </div>
                    <button type="button" wire:click="decrease('{{ $id }}')" class="btn size-8 bg-slate-100 p-0" aria-label="Decrease quantity">−</button>
                    <input type="number" min="1" max="100000" value="{{ $entry['qty'] }}"
                        x-data x-on:change="const input = $event.target; $wire.setQuantity(@js($id), input.value).then(() => { input.value = $wire.cart[@js($id)]?.qty ?? ''; })"
                        class="w-12 rounded border border-slate-200 py-1 text-center text-sm" aria-label="Quantity">
                    <button type="button" wire:click="increase('{{ $id }}')" class="btn size-8 bg-slate-100 p-0" aria-label="Increase quantity">+</button>
                    <button type="button" wire:click="remove('{{ $id }}')" class="btn size-8 p-0 text-slate-400 hover:text-rose-600" aria-label="Remove item">✕</button>
                </div>
                @error("cart.$id") <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
            @empty
                <p class="py-4 text-center text-sm text-slate-400">Tap a product to add it to the cart.</p>
            @endforelse
        </div>

        @if ($preOrderMode)
            <div class="grid grid-cols-2 gap-2">
                <label class="text-sm">Pickup date<input type="date" wire:model="pickupDate" class="field" @unless($editing) min="{{ today()->toDateString() }}" @endunless></label>
                <label class="text-sm">Pickup time (optional)<input type="time" wire:model="pickupTime" class="field"></label>
            </div>
            @error('pickupDate') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
            @error('pickupTime') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
        @else
            <label class="block text-sm">Sale date<input type="datetime-local" wire:model="soldAt" class="field"></label>
            @error('soldAt') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <button type="button" wire:click="$set('payLater', false)" @class(['chip', 'chip-on' => ! $payLater])>Paid now</button>
                <button type="button" wire:click="$set('payLater', true)" @class(['chip', 'chip-on' => $payLater])>Pay later</button>
            </div>
        @endif

        @if ($editing)
            <p class="text-sm">Customer {{ $editing->customer->name }}</p>
            <p class="text-sm">Deposit {{ idr($editing->deposit) }}</p>
        @else
            <x-customer-picker :matches="$customerMatches" :search="$customerSearch" :selected="$customerId" :adding="$newCustomer" :required="$preOrderMode || $payLater" />
        @endif

        @if ($preOrderMode && ! $editing)
            <label class="block text-sm">Deposit (Rp)<input type="number" min="0" wire:model.live="deposit" class="field"></label>
            @if ($deposit > 0)
                <x-payment-methods field="depositMethod" :method="$depositMethod" label="Deposit method" />
            @endif
        @elseif (! $preOrderMode && ! $payLater)
            <x-payment-methods field="method" :method="$method" />
        @endif
        @error('deposit') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
        @error('preOrder') <p class="text-sm text-rose-600">{{ $message }}</p> @enderror

        <label class="block space-y-1">
            <span class="text-sm font-medium">Note <span class="font-normal text-slate-400">(optional)</span></span>
            <input type="text" wire:model="note" maxlength="255" class="field">
            @error('note') <span class="text-sm text-rose-600">{{ $message }}</span> @enderror
        </label>

        <div class="flex items-center justify-between border-t border-slate-200 pt-3">
            <span class="text-slate-500">Total</span>
            <span class="text-2xl font-bold tabular-nums">{{ idr($total) }}</span>
        </div>
        <button class="btn w-full bg-emerald-700 py-3 text-base text-white hover:bg-emerald-800" @disabled(! $cart) wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="save">{{ $preOrderMode ? 'Save pre-order' : 'Save sale' }}</span>
            <span wire:loading wire:target="save">Saving…</span>
        </button>
    </form>

    {{-- mobile: sticky total above bottom nav --}}
    @if ($cart)
        <a href="#cart" class="fixed inset-x-3 bottom-20 z-10 flex items-center justify-between rounded-xl bg-emerald-700 px-4 py-3 text-white shadow-lg lg:hidden">
            <span class="text-sm">{{ array_sum(array_column($cart, 'qty')) }} {{ Str::plural('item', array_sum(array_column($cart, 'qty'))) }} · <b class="tabular-nums">{{ idr($total) }}</b></span>
            <span class="font-semibold">View cart ↓</span>
        </a>
    @endif
    @if ($picker)
        <x-item-picker :product="$picker" :price="$pickerPrice" :quantity="$pickerQty" :pre-order-mode="$preOrderMode" />
    @endif
</div>
