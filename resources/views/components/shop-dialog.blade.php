@props(['close', 'action', 'title', 'confirm' => 'Confirm'])

<div {{ $attributes->class('fixed inset-0 z-30 flex items-end justify-center bg-ink/40 md:items-center') }}
     wire:click.self="{{ $close }}" x-data x-on:keydown.escape.window="$wire.{{ $close }}()">
    <form wire:submit="{{ $action }}" role="dialog" aria-modal="true" aria-label="{{ $title }}"
          x-trap.inert.noscroll="true" class="max-h-[90vh] w-full max-w-md space-y-3 overflow-y-auto rounded-t-[26px] bg-surface p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] shadow-[0_-10px_30px_rgba(30,42,28,.18)] md:rounded-2xl">
        <div class="mx-auto h-1 w-9 rounded-full bg-line md:hidden" aria-hidden="true"></div>
        <h2 class="text-lg font-extrabold">{{ $title }}</h2>
        {{ $slot }}
        <div class="flex justify-end gap-2 pt-2">
            <x-button wire:click="{{ $close }}">{{ $confirm === 'Confirm' && $title === 'Cancel pre-order' ? 'Back' : 'Cancel' }}</x-button>
            <x-button type="submit" variant="primary" wire:loading.attr="disabled">{{ $confirm }}</x-button>
        </div>
    </form>
</div>
