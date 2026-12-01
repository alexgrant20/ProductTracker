@props(['matches', 'search', 'selected', 'adding', 'required'])

<div class="space-y-1" x-data x-on:keydown.arrow-down.prevent="($event.target.nextElementSibling?.matches('button') ? $event.target.nextElementSibling : $refs.options?.querySelector('button'))?.focus()"
    x-on:keydown.arrow-up.prevent="($event.target.previousElementSibling?.matches('button') ? $event.target.previousElementSibling : $refs.search)?.focus()">
    <label class="block text-sm">Customer {{ $required ? '(required)' : '(optional)' }}
        <input type="search" x-ref="search" wire:model.live.debounce.250ms="customerSearch" class="field" placeholder="Search name or phone"
            x-on:keydown.enter.prevent="$refs.options?.querySelector('button')?.click()">
    </label>
    @if ($adding)
        <label class="block text-sm">Phone for {{ $search }} (optional)<input type="tel" wire:model="customerPhone" class="field"></label>
    @elseif (! $selected && trim($search) !== '')
        <div x-ref="options" class="grid gap-1">
            @foreach ($matches as $customer)
                <button type="button" class="btn justify-start bg-slate-100" wire:click="selectCustomer({{ $customer->id }})">
                    {{ $customer->name }} @if ($customer->phone) · {{ $customer->phone }} @endif
                </button>
            @endforeach
            @unless (collect($matches)->contains(fn ($customer) => mb_strtolower($customer->name) === mb_strtolower(trim($search))))
                <button type="button" class="btn justify-start text-emerald-700" wire:click="addCustomer">+ Add "{{ trim($search) }}"</button>
            @endunless
        </div>
    @endif
    @foreach (['customerId', 'customerSearch', 'customerPhone'] as $field)
        @error($field) <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
    @endforeach
</div>
