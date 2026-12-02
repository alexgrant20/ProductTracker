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

<div class="grid min-w-0 gap-3.5 pb-20 lg:grid-cols-[minmax(0,1fr)_290px] lg:items-start lg:pb-0"
     x-data="{ cartOpen: @js($errors->any()), desktopCart: window.matchMedia('(min-width: 64rem)').matches }"
     x-init="$wire.$interceptMessage('save', ({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(() => { if ($wire.$errors.any()) cartOpen = true })))"
     x-on:resize.window="desktopCart = window.matchMedia('(min-width: 64rem)').matches"
     x-on:keydown.escape.window="if (!desktopCart) cartOpen = false">
    <x-panel class="space-y-4">
        <x-page-header :title="$editing ? 'Edit pre-order #'.$editing->id : 'Cashier'">
            @unless ($editing)
                <x-segmented name="mode" model="mode" :options="['sale' => 'Sale', 'pre-order' => 'Pre-order']" :value="$mode" :buttons="true" aria-label="Cashier mode" />
            @endunless
        </x-page-header>
        <div class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-center">
            <div class="relative shrink-0">
                <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
                <x-input wire:model.live.debounce.250ms="search" type="search" placeholder="Search products…" aria-label="Search products" class="!pl-9" />
            </div>
            <div class="-mx-1 flex min-w-0 gap-2 overflow-x-auto p-1 [scrollbar-width:none]">
                <x-chip wire:click="$set('category', '')" :active="$category === ''">All</x-chip>
                @foreach ($categories as $cat)
                    <x-chip wire:click="$set('category', {{ \Illuminate\Support\Js::from($cat) }})" :active="$category === $cat">{{ $cat }}</x-chip>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($products as $product)
                @php
                    $qty = collect($cart)->whereIn('variant_id', $product->variants->modelKeys())->sum('qty');
                    $stock = $product->variants->sum('stock');
                    $minimumPrice = $product->variants->min('price');
                @endphp
                <button wire:click="add({{ $product->id }})" wire:key="p-{{ $product->id }}" @disabled(! $preOrderMode && $stock === 0)
                        @class(['relative flex min-w-0 cursor-pointer items-center gap-3 rounded-2xl bg-surface p-3 text-left transition active:scale-95 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50',
                                'ring-2 ring-ink' => $qty, 'ring-1 ring-line' => ! $qty])>
                    @if ($qty)
                        <span class="absolute -top-2 -right-1 min-w-6 rounded-full bg-ink px-1.5 py-0.5 text-center text-xs font-extrabold text-leaf tabular-nums">{{ $qty }}</span>
                    @endif
                    <x-product-thumb :name="$product->name" :category="$product->category" />
                    <span class="min-w-0">
                        <span class="block text-sm font-extrabold [overflow-wrap:anywhere]">{{ $product->name }}</span>
                        <span class="block text-sm font-extrabold text-moss tabular-nums">{{ $minimumPrice !== $product->variants->max('price') ? 'from ' : '' }}{{ idr($minimumPrice) }}</span>
                        <x-stock-badge :stock="$stock">{{ $stock ? 'Stock '.$stock : 'Out of stock' }}</x-stock-badge>
                    </span>
                </button>
            @empty
                <x-empty-state message="Product not found." class="col-span-full">
                    <x-button :href="route('products', absolute: false)" wire:navigate>Add a product</x-button>
                </x-empty-state>
            @endforelse
        </div>
    </x-panel>

    <div x-cloak x-show="cartOpen && !desktopCart" x-on:click="cartOpen = false"
         class="fixed inset-0 z-30 bg-ink/40 lg:hidden print:hidden" aria-hidden="true"></div>
    <form id="cart" wire:submit="save" x-cloak x-show="cartOpen || desktopCart"
          x-trap.inert.noscroll="cartOpen && !desktopCart && !$wire.pickerProductId"
          x-bind:role="desktopCart ? null : 'dialog'" x-bind:aria-modal="desktopCart ? null : 'true'" aria-labelledby="cart-title"
          class="fixed inset-x-0 bottom-0 z-30 max-h-[90dvh] min-w-0 space-y-3 overflow-y-auto rounded-t-[26px] bg-surface p-4 pb-[max(1rem,env(safe-area-inset-bottom))] ring-1 ring-line max-lg:shadow-[0_-10px_30px_rgba(30,42,28,.18)] lg:sticky lg:top-3.5 lg:z-auto lg:max-h-[calc(100dvh-1.75rem)] lg:rounded-2xl print:hidden">
        <div class="mx-auto h-1 w-9 rounded-full bg-line lg:hidden" aria-hidden="true"></div>
        <div class="flex items-center justify-between gap-2">
            <h2 id="cart-title" class="font-extrabold">Current order</h2>
            <x-button size="icon" variant="ghost" icon="close" aria-label="Close cart" x-on:click="cartOpen = false" class="lg:hidden" />
        </div>
        @error('cart') <x-card role="alert" class="!bg-berry !p-2 text-sm text-berry-ink">{{ $message }}</x-card> @enderror

        <div class="divide-y divide-line">
            @forelse ($cart as $id => $entry)
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 py-2" wire:key="c-{{ $id }}">
                    @php($cartProduct = $products->first(fn ($product) => $product->variants->contains('id', $entry['variant_id'])))
                    <x-product-thumb :name="$inCart[$id]['product_name'] ?? 'Product (deleted)'" :category="$cartProduct?->category" size="sm" />
                    <div class="min-w-0 flex-1 lg:basis-3/4">
                        <div class="break-words text-sm font-extrabold [overflow-wrap:anywhere]">{{ $inCart[$id]['product_name'] ?? 'Product (deleted)' }}</div>
                        @if ($inCart[$id]['options'] ?? null)
                            <div class="break-words text-xs text-muted [overflow-wrap:anywhere]">{{ $inCart[$id]['options'] }}</div>
                        @endif
                        <div class="text-xs font-extrabold text-muted tabular-nums">{{ idr(($inCart[$id]['price'] ?? 0) * $entry['qty']) }}</div>
                    </div>
                    <div class="ml-auto flex shrink-0 items-center gap-1">
                        <x-button size="icon" icon="minus" class="!size-9 !rounded-full" wire:click="decrease('{{ $id }}')" aria-label="Decrease quantity" />
                        <x-input type="number" min="1" max="100000" value="{{ $entry['qty'] }}"
                            x-data x-on:change="const input = $event.target; $wire.setQuantity({{ \Illuminate\Support\Js::from($id) }}, input.value).then(() => { input.value = $wire.cart[{{ \Illuminate\Support\Js::from($id) }}]?.qty ?? ''; })"
                            class="!w-14 !px-1 !py-1 text-center tabular-nums [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" aria-label="Quantity" />
                        <x-button size="icon" icon="plus" class="!size-9 !rounded-full" wire:click="increase('{{ $id }}')" aria-label="Increase quantity" />
                        <x-button variant="danger" size="icon" icon="close" class="!size-9" wire:click="remove('{{ $id }}')" aria-label="Remove item" />
                    </div>
                </div>
                @error("cart.$id") <p class="text-xs text-berry-ink">{{ $message }}</p> @enderror
            @empty
                <x-empty-state message="Tap a product to add it to the cart." />
            @endforelse
        </div>

        @if ($preOrderMode)
            <div class="grid grid-cols-2 gap-2">
                <x-input label="Pickup date" type="date" wire:model="pickupDate" :min="$editing ? null : today()->toDateString()" />
                <x-input label="Pickup time (optional)" type="time" wire:model="pickupTime" />
            </div>
            @error('pickupDate') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
            @error('pickupTime') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
        @else
            <x-input label="Sale date" type="datetime-local" wire:model="soldAt" />
            @error('soldAt') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
            <div class="flex gap-2">
                <x-chip wire:click="$set('payLater', false)" :active="! $payLater">Paid now</x-chip>
                <x-chip wire:click="$set('payLater', true)" :active="$payLater">Pay later</x-chip>
            </div>
        @endif

        @if ($editing)
            <p class="text-sm">Customer {{ $editing->customer->name }}</p>
            <p class="text-sm">Deposit {{ idr($editing->deposit) }}</p>
        @else
            <x-customer-picker :matches="$customerMatches" :search="$customerSearch" :selected="$customerId" :adding="$newCustomer" :required="$preOrderMode || $payLater" />
        @endif

        @if ($preOrderMode && ! $editing)
            <x-input label="Deposit (Rp)" type="number" min="0" wire:model.live="deposit" />
            @if ($deposit > 0)
                <x-payment-methods field="depositMethod" :method="$depositMethod" label="Deposit method" />
            @endif
        @elseif (! $preOrderMode && ! $payLater)
            <x-payment-methods field="method" :method="$method" />
        @endif
        @error('deposit') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
        @error('preOrder') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror

        <x-input label="Note (optional)" type="text" wire:model="note" maxlength="255" />
        @error('note') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror

        <div class="flex items-center justify-between border-t border-line pt-3">
            <span class="text-muted">Total</span>
            <span class="text-[26px] font-extrabold tabular-nums">{{ idr($total) }}</span>
        </div>
        <x-button type="submit" variant="primary" class="w-full text-base" :disabled="! $cart" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="save">{{ $preOrderMode ? 'Save pre-order' : 'Pay '.idr($total) }}</span>
            <span wire:loading wire:target="save">Saving…</span>
        </x-button>
    </form>

    @if ($cart)
        @php($itemCount = array_sum(array_column($cart, 'qty')))
        <button type="button" x-on:click="cartOpen = true" x-bind:aria-expanded="cartOpen" aria-controls="cart"
                class="fixed inset-x-3.5 bottom-[calc(6rem+env(safe-area-inset-bottom))] z-10 flex cursor-pointer items-center justify-between gap-2 rounded-xl bg-leaf px-4 py-3 text-left text-sm font-extrabold text-ink tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2 md:bottom-4 md:left-[92px] lg:hidden print:hidden">
            <span>{{ $itemCount }} {{ Str::plural('item', $itemCount) }} · {{ idr($total) }}</span>
            <span>View cart</span>
        </button>
    @endif
    @if ($picker)
        <x-item-picker :product="$picker" :price="$pickerPrice" :quantity="$pickerQty" :pre-order-mode="$preOrderMode" />
    @endif
</div>
