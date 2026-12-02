<?php

use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Products')] class extends Component
{
    public string $search = '';

    public string $filterCategory = '';

    // add/edit form
    public bool $showForm = false;

    #[\Livewire\Attributes\Locked]
    public ?int $editId = null;

    public string $name = '';

    public string $category = '';

    public array $variants = [['id' => null, 'name' => '', 'price' => '', 'cost_price' => '', 'stock' => '']];

    public array $optionGroups = [];

    public function addSize(): void
    {
        $this->variants[] = ['id' => null, 'name' => '', 'price' => '', 'cost_price' => '', 'stock' => ''];
    }

    public function removeSize(int $index): void
    {
        if (count($this->variants) > 1) {
            unset($this->variants[$index]);
        }
    }

    // add-stock dialog
    public ?int $stockId = null;

    public $addQty = '';

    public function mount(): void
    {
        if ($id = request()->integer('stock')) {
            $this->openStock($id);
        }
    }

    public function create(): void
    {
        $this->reset('editId', 'name', 'category', 'variants', 'optionGroups');
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $p = Product::findOrFail($id);
        $this->fill(['editId' => $p->id, 'name' => $p->name, 'category' => (string) $p->category,
            'variants' => $p->variants->map->only(['id', 'name', 'price', 'cost_price', 'stock'])->all(),
            'optionGroups' => $p->optionGroups->modelKeys()]);
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        foreach ($this->variants as &$variant) {
            $variant['name'] = trim($variant['name'] ?? '');
        }
        unset($variant);
        $data = $this->validate([
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:50',
            'variants' => 'required|array|min:1',
            'variants.*.id' => 'nullable|integer|distinct',
            'variants.*.name' => [count($this->variants) > 1 ? 'required' : 'nullable', 'string', 'max:255', 'distinct:ignore_case'],
            'variants.*.cost_price' => 'required|integer|min:0|max:1000000000',
            'variants.*.price' => 'required|integer|min:0|max:1000000000',
            'variants.*.stock' => 'required|integer|min:0|max:1000000000',
            'optionGroups' => 'array',
            'optionGroups.*' => 'integer|exists:option_groups,id',
        ]);
        DB::transaction(function () use ($data) {
            $product = $this->editId ? Product::lockForUpdate()->findOrFail($this->editId) : new Product;
            $product->fill(['name' => $data['name'], 'category' => trim($data['category'] ?? '') ?: null])->save();
            $ids = [];
            foreach ($data['variants'] as $row) {
                $variant = isset($row['id']) ? $product->variants()->findOrFail($row['id']) : new ProductVariant;
                $variant->fill(array_replace($row, ['name' => $row['name'] !== '' ? $row['name'] : null]));
                $product->variants()->save($variant);
                $ids[] = $variant->id;
            }
            $product->variants()->whereNotIn('id', $ids)->delete();
            $groupIds = OptionGroup::whereKey($data['optionGroups'])->orderBy('id')->lockForUpdate()->pluck('id');
            if ($groupIds->count() !== count(array_unique($data['optionGroups']))) {
                throw ValidationException::withMessages(['optionGroups' => 'An option group is unavailable.']);
            }
            $product->optionGroups()->sync($groupIds->all());
        }, 3);
        $this->showForm = false;
    }

    public function delete(int $id): void
    {
        Product::findOrFail($id)->delete();
    }

    public function openStock(int $id): void
    {
        $this->stockId = $id;
        $this->reset('addQty');
        $this->resetErrorBag();
    }

    public function addStock(): void
    {
        $this->validate(['addQty' => 'required|integer|min:1|max:1000000']);
        ProductVariant::findOrFail($this->stockId)->increment('stock', (int) $this->addQty);
        $this->stockId = null;
    }

    public function with(): array
    {
        return [
            'products' => Product::with('variants', 'optionGroups')->filter($this->search, $this->filterCategory)->orderBy('name')->get(),
            'categories' => Product::categories(),
            'groups' => OptionGroup::orderBy('name')->get(),
            'stockProduct' => $this->stockId ? ProductVariant::with('product')->find($this->stockId) : null,
        ];
    }
};
?>

<x-panel class="space-y-4">
    <x-page-header title="Products">
        <x-button variant="primary" wire:click="create">+ New product</x-button>
    </x-page-header>
    <x-product-tabs />

    <div class="flex flex-wrap gap-2 sm:flex-nowrap">
        <x-input wire:model.live.debounce.250ms="search" type="search" placeholder="Search products…" aria-label="Search products" />
        <x-select wire:model.live="filterCategory" class="!w-auto" aria-label="Category">
            <option value="">All categories</option>
            @foreach ($categories as $c)
                <option>{{ $c }}</option>
            @endforeach
        </x-select>
    </div>

    <x-card class="divide-y divide-line !p-0">
        @forelse ($products as $p)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 p-4" wire:key="p-{{ $p->id }}">
                <x-product-thumb :name="$p->name" :category="$p->category" size="sm" />
                <div class="min-w-0 flex-1 basis-36">
                    <div class="break-words font-extrabold [overflow-wrap:anywhere]">{{ $p->name }}</div>
                    <div class="text-xs text-muted">{{ $p->category ?: 'Uncategorized' }}</div>
                </div>
                <div class="flex min-w-0 flex-wrap gap-1">
                    @foreach ($p->optionGroups as $group)
                        <x-pill>{{ $group->name }}</x-pill>
                    @endforeach
                    <x-button size="sm" wire:click="edit({{ $p->id }})">Edit</x-button>
                    <x-button variant="danger" size="sm" wire:click="delete({{ $p->id }})" wire:confirm="Delete {{ $p->name }}? Past sales will be kept.">Delete</x-button>
                </div>
                @foreach ($p->variants as $variant)
                    <div @class(['flex min-w-0 flex-wrap items-center gap-2 text-sm', 'w-full' => $variant->name !== null]) wire:key="variant-{{ $variant->id }}">
                        @if ($variant->name)
                            <span class="min-w-0 flex-1 break-all font-medium">{{ $variant->name }}</span>
                        @endif
                        <b>{{ idr($variant->price) }}</b>
                        <span class="text-xs text-muted">Cost {{ idr($variant->cost_price) }}</span>
                        <x-stock-badge :stock="$variant->stock">Stock {{ $variant->stock }}</x-stock-badge>
                        <x-button variant="secondary" size="sm" wire:click="openStock({{ $variant->id }})" class="!text-moss">+ Stock</x-button>
                    </div>
                @endforeach
            </div>
        @empty
            <x-empty-state message="No products yet." />
        @endforelse
    </x-card>

    {{-- add/edit modal (bottom sheet on mobile) --}}
    @if ($showForm)
        <div class="fixed inset-0 z-30 flex items-end justify-center bg-ink/40 md:items-center" wire:click.self="$set('showForm', false)">
            <form wire:submit="save" class="max-h-[90dvh] w-full max-w-md space-y-3 overflow-y-auto rounded-t-[26px] bg-surface p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-[0_-10px_30px_rgba(30,42,28,.18)] md:rounded-2xl">
                <div class="mx-auto h-1 w-9 rounded-full bg-line md:hidden" aria-hidden="true"></div>
                <h2 class="text-lg font-extrabold">{{ $editId ? 'Edit product' : 'New product' }}</h2>
                @foreach ([['name', 'Name', 'text'], ['category', 'Category', 'text']] as [$field, $label, $type])
                    <x-input :label="$label" :type="$type" wire:model="{{ $field }}" :min="$type === 'number' ? 0 : null"
                        :inputmode="$type === 'number' ? 'numeric' : null" :list="$field === 'category' ? 'categories' : null" />
                    @error($field) <span class="text-sm text-berry-ink">{{ $message }}</span> @enderror
                @endforeach
                <fieldset class="space-y-2">
                    <legend class="font-semibold">Variants</legend>
                    @foreach ($variants as $index => $variant)
                        <div class="grid grid-cols-2 gap-2" wire:key="size-form-{{ $index }}">
                            @foreach (['name' => 'Size name', 'price' => 'Price (Rp)', 'cost_price' => 'Cost (Rp)', 'stock' => 'Stock'] as $field => $label)
                                <x-input :label="$label" type="{{ $field === 'name' ? 'text' : 'number' }}" min="0" wire:model="variants.{{ $index }}.{{ $field }}" />
                            @endforeach
                            <x-button type="button" wire:click="removeSize({{ $index }})" :disabled="count($variants) < 2">Remove size</x-button>
                        </div>
                    @endforeach
                    <x-button type="button" wire:click="addSize">+ Add size</x-button>
                </fieldset>
                <fieldset class="space-y-1">
                    <legend class="font-semibold">Option groups</legend>
                    @foreach ($groups as $group)
                        <label class="flex items-start gap-2 break-all text-sm">
                            <input type="checkbox" class="size-4 shrink-0 accent-moss focus-visible:outline-moss" wire:model="optionGroups" value="{{ $group->id }}"> {{ $group->name }}
                        </label>
                    @endforeach
                </fieldset>
                @foreach ($errors->all() as $error)
                    <p class="text-sm text-berry-ink">{{ $error }}</p>
                @endforeach
                <datalist id="categories">
                    @foreach ($categories as $c) <option value="{{ $c }}"> @endforeach
                </datalist>
                <div class="flex justify-end gap-2 pt-2">
                    <x-button type="button" wire:click="$set('showForm', false)">Cancel</x-button>
                    <x-button type="submit" variant="primary">Save</x-button>
                </div>
            </form>
        </div>
    @endif

    {{-- add stock modal --}}
    @if ($stockProduct)
        <div class="fixed inset-0 z-30 flex items-end justify-center bg-ink/40 md:items-center" wire:click.self="$set('stockId', null)">
            <form wire:submit="addStock" class="w-full max-w-sm space-y-3 rounded-t-[26px] bg-surface p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-[0_-10px_30px_rgba(30,42,28,.18)] md:rounded-2xl">
                <div class="mx-auto h-1 w-9 rounded-full bg-line md:hidden" aria-hidden="true"></div>
                <h2 class="text-lg font-extrabold">Add stock</h2>
                <p class="text-sm text-muted">{{ $stockProduct->label }} · current stock <b>{{ $stockProduct->stock }}</b></p>
                <x-input type="number" wire:model="addQty" min="1" inputmode="numeric" placeholder="Quantity to add" autofocus />
                @error('addQty') <span class="text-sm text-berry-ink">{{ $message }}</span> @enderror
                <div class="flex justify-end gap-2">
                    <x-button type="button" wire:click="$set('stockId', null)">Cancel</x-button>
                    <x-button type="submit" variant="primary">Add</x-button>
                </div>
            </form>
        </div>
    @endif
</x-panel>
