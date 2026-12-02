@props(['product', 'price', 'quantity', 'preOrderMode'])

<x-sheet :backdrop-attributes="$attributes" wire-close="closePicker" close="$wire.closePicker()"
    wire:submit="addPicked" aria-labelledby="item-picker-title" class="max-h-[90dvh]"
    x-on:keydown.enter="if ($event.target.type === 'radio') { $event.preventDefault(); $el.requestSubmit(); }">
    <div class="flex items-start justify-between gap-2">
        <h2 id="item-picker-title" class="min-w-0 break-words text-lg font-extrabold">{{ $product->name }}</h2>
        <x-button size="icon" variant="ghost" icon="close" wire:click="closePicker" aria-label="Close item picker" />
    </div>
    @if ($product->variants->count() > 1)
        <fieldset class="min-w-0">
            <legend class="text-sm font-medium">Size</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($product->variants as $variant)
                    <x-chip as="label" class="min-w-0 max-w-full !p-0 focus-within:ring-2 focus-within:ring-moss">
                        <input type="radio" name="picker-size" wire:model.live.number="pickerVariantId" value="{{ $variant->id }}"
                            class="peer sr-only" @disabled(! $preOrderMode && $variant->stock === 0)>
                        <span class="inline-block max-w-full rounded-full bg-surface px-3 py-2 text-sm font-extrabold whitespace-normal break-all text-muted peer-checked:bg-ink peer-checked:text-panel peer-focus-visible:outline peer-disabled:opacity-50">
                            {{ $variant->name }} · {{ idr($variant->price) }} · Stock {{ $variant->stock }}
                        </span>
                    </x-chip>
                @endforeach
            </div>
        </fieldset>
    @endif
    @foreach ($product->optionGroups as $group)
        <fieldset class="min-w-0">
            <legend class="break-words text-sm font-medium">{{ $group->name }}</legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($group->options as $option)
                    <x-chip as="label" class="min-w-0 max-w-full !p-0 focus-within:ring-2 focus-within:ring-moss">
                        <input type="radio" name="picker-group-{{ $group->id }}" wire:model.live="pickerOptions.{{ $group->id }}"
                            value="{{ $option->id }}" class="peer sr-only">
                        <span class="inline-block max-w-full rounded-full bg-surface px-3 py-2 text-sm font-extrabold whitespace-normal break-all text-muted peer-checked:bg-ink peer-checked:text-panel peer-focus-visible:outline peer-disabled:opacity-50">
                            {{ $option->name }}{{ $option->extra_price ? ' +'.idr($option->extra_price) : '' }}
                        </span>
                    </x-chip>
                @endforeach
            </div>
        </fieldset>
    @endforeach
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2" aria-label="Quantity">
            <x-button size="icon" icon="minus" class="!rounded-full" wire:click="$set('pickerQty', {{ max(1, $quantity - 1) }})" aria-label="Decrease quantity" />
            <span>{{ $quantity }}</span>
            <x-button size="icon" icon="plus" class="!rounded-full" wire:click="$set('pickerQty', {{ min(100000, $quantity + 1) }})" aria-label="Increase quantity" />
        </div>
        <x-button type="submit" variant="primary" wire:loading.attr="disabled" :disabled="$price === null">Add · {{ idr(($price ?? 0) * $quantity) }}</x-button>
    </div>
    @error('cart') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
    @error('pickerQty') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
</x-sheet>
