@props(['close', 'action', 'title', 'confirm' => 'Confirm'])

<div class="fixed inset-0 z-30 flex items-end justify-center bg-slate-900/40 md:items-center"
     wire:click.self="{{ $close }}" x-data x-on:keydown.escape.window="$wire.{{ $close }}()">
    <form wire:submit="{{ $action }}" role="dialog" aria-modal="true" aria-label="{{ $title }}"
          x-trap.inert.noscroll="true" class="max-h-[90vh] w-full max-w-md space-y-3 overflow-y-auto rounded-t-2xl bg-white p-5 md:rounded-2xl">
        <h2 class="text-lg font-semibold">{{ $title }}</h2>
        {{ $slot }}
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" wire:click="{{ $close }}" class="btn border border-slate-200">{{ $confirm === 'Confirm' && $title === 'Cancel pre-order' ? 'Back' : 'Cancel' }}</button>
            <button class="btn bg-emerald-700 text-white hover:bg-emerald-800" wire:loading.attr="disabled">{{ $confirm }}</button>
        </div>
    </form>
</div>
