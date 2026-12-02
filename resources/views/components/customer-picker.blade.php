@props(['matches', 'search', 'selected', 'adding', 'required'])

<div {{ $attributes->class('space-y-1') }} x-data x-on:keydown.arrow-down.prevent="($event.target.nextElementSibling?.matches('button') ? $event.target.nextElementSibling : $refs.options?.querySelector('button'))?.focus()"
    x-on:keydown.arrow-up.prevent="($event.target.previousElementSibling?.matches('button') ? $event.target.previousElementSibling : $refs.search)?.focus()">
    <x-input name="customerSearch" :label="$required ? 'Customer (required)' : 'Customer (optional)'" type="search" x-ref="search" wire:model.live.debounce.250ms="customerSearch" placeholder="Search name or phone"
        x-on:keydown.enter.prevent="$refs.options?.querySelector('button')?.click()" />
    @if ($adding)
        <x-input :label="'Phone for '.$search.' (optional)'" type="tel" name="customerPhone" wire:model="customerPhone" />
    @elseif (! $selected && trim($search) !== '')
        <div x-ref="options" class="grid gap-1">
            @foreach ($matches as $customer)
                <x-button class="!justify-start whitespace-normal break-words text-left" wire:click="selectCustomer({{ $customer->id }})">
                    {{ $customer->name }} @if ($customer->phone) · {{ $customer->phone }} @endif
                </x-button>
            @endforeach
            @unless (collect($matches)->contains(fn ($customer) => mb_strtolower($customer->name) === mb_strtolower(trim($search))))
                <x-button variant="ghost" class="!justify-start whitespace-normal break-words text-left" wire:click="addCustomer">+ Add "{{ trim($search) }}"</x-button>
            @endunless
        </div>
    @endif
    @error('customerId') <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
    @unless ($adding)
        <x-field name="customerPhone" />
    @endunless
</div>
