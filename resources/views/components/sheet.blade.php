@props(['close'])

<div x-data class="sheet-backdrop sheet-overlay" wire:click.self="{{ $close }}"
    x-on:keydown.escape.window="$wire.$call(@js($close))">
    <form {{ $attributes->class('sheet-surface sheet-shadow sheet-form max-w-md overflow-y-auto md:rounded-2xl') }}
        role="dialog" aria-modal="true" x-trap.inert.noscroll="true">
        <div class="sheet-handle md:hidden" aria-hidden="true"></div>
        {{ $slot }}
    </form>
</div>
