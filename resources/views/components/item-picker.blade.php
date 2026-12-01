@props(['product', 'price', 'quantity', 'preOrderMode'])

<div class="fixed inset-0 z-30 flex items-end justify-center bg-slate-900/40 md:items-center"
    wire:click.self="closePicker" x-data x-on:keydown.escape.window="$wire.closePicker()">
    <form wire:submit="addPicked" role="dialog" aria-modal="true" x-trap.inert.noscroll="true"
        x-on:keydown.enter="if ($event.target.type === 'radio') { $event.preventDefault(); $el.requestSubmit(); }" aria-labelledby="item-picker-title"
        class="max-h-[90dvh] w-full max-w-md space-y-3 overflow-y-auto rounded-t-2xl bg-white p-5 md:rounded-2xl">
        <div class="flex items-start justify-between gap-2">
            <h2 id="item-picker-title" class="min-w-0 break-words text-lg font-semibold">{{ $product->name }}</h2>
            <button type="button" wire:click="closePicker" class="btn" aria-label="Close item picker">×</button>
        </div>
        @if ($product->variants->count() > 1)
            <fieldset class="min-w-0">
                <legend class="text-sm font-medium">Size</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($product->variants as $variant)
                        <label class="min-w-0 max-w-full">
                            <input type="radio" name="picker-size" wire:model.live.number="pickerVariantId" value="{{ $variant->id }}"
                                class="peer sr-only" @disabled(! $preOrderMode && $variant->stock === 0)>
                            <span class="chip inline-block max-w-full whitespace-normal break-all peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white peer-focus-visible:outline peer-disabled:opacity-40">
                                {{ $variant->name }} · {{ idr($variant->price) }} · Stock {{ $variant->stock }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endif
        @foreach ($product->optionGroups as $group)
            <fieldset class="min-w-0">
                <legend class="break-words text-sm font-medium">{{ $group->name }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach ($group->options as $option)
                        <label class="min-w-0 max-w-full">
                            <input type="radio" name="picker-group-{{ $group->id }}" wire:model.live="pickerOptions.{{ $group->id }}"
                                value="{{ $option->id }}" class="peer sr-only">
                            <span class="chip inline-block max-w-full whitespace-normal break-all peer-checked:border-emerald-700 peer-checked:bg-emerald-700 peer-checked:text-white peer-focus-visible:outline">
                                {{ $option->name }}{{ $option->extra_price ? ' +'.idr($option->extra_price) : '' }}
                            </span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        @endforeach
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2" aria-label="Quantity">
                <button type="button" class="btn bg-slate-100" wire:click="$set('pickerQty', {{ max(1, $quantity - 1) }})" aria-label="Decrease quantity">−</button>
                <span>{{ $quantity }}</span>
                <button type="button" class="btn bg-slate-100" wire:click="$set('pickerQty', {{ min(100000, $quantity + 1) }})" aria-label="Increase quantity">+</button>
            </div>
            <button class="btn bg-emerald-700 text-white" wire:loading.attr="disabled" @disabled($price === null)>Add · {{ idr(($price ?? 0) * $quantity) }}</button>
        </div>
        @error('cart') <p class="text-sm text-rose-700">{{ $message }}</p> @enderror
        @error('pickerQty') <p class="text-sm text-rose-700">{{ $message }}</p> @enderror
    </form>
</div>
