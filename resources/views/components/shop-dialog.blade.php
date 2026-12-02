@props(['close', 'action', 'title', 'confirm' => 'Confirm', 'cancel' => 'Cancel'])

<x-sheet :backdrop-attributes="$attributes" :wire-close="$close" :close="'$wire.'.$close.'()'"
    wire:submit="{{ $action }}" aria-label="{{ $title }}" class="max-h-[90vh]">
    <h2 class="text-lg font-extrabold">{{ $title }}</h2>
    {{ $slot }}
    <div class="dialog-actions pt-2">
        <x-button wire:click="{{ $close }}">{{ $cancel }}</x-button>
        <x-button type="submit" variant="primary" wire:loading.attr="disabled">{{ $confirm }}</x-button>
    </div>
</x-sheet>
