@props(['close', 'action', 'title', 'confirm' => 'Confirm'])

<x-sheet :backdrop-attributes="$attributes" :wire-close="$close" :close="'$wire.'.$close.'()'"
    wire:submit="{{ $action }}" aria-label="{{ $title }}" class="max-h-[90vh]">
    <h2 class="text-lg font-extrabold">{{ $title }}</h2>
    {{ $slot }}
    <div class="flex justify-end gap-2 pt-2">
        <x-button wire:click="{{ $close }}">{{ $confirm === 'Confirm' && $title === 'Cancel pre-order' ? 'Back' : 'Cancel' }}</x-button>
        <x-button type="submit" variant="primary" wire:loading.attr="disabled">{{ $confirm }}</x-button>
    </div>
</x-sheet>
