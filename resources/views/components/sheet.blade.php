@props([
    'mode' => 'dialog',
    'close',
    'wireClose' => null,
    'open' => 'true',
    'trapUnless' => null,
    'backdropAttributes' => new \Illuminate\View\ComponentAttributeBag,
])

@php
    $sticky = $mode === 'sticky';
    $dock = $mode === 'dock';
    $tag = $dock ? 'div' : 'form';
    $overlayOpen = "$open && wide === false";
    $trap = $sticky ? $overlayOpen.($trapUnless ? " && !($trapUnless)" : '') : $open;
@endphp

@if ($sticky)
    <div class="contents" x-data="{ wide: window.matchMedia('(min-width: 64rem)').matches }"
         x-on:resize.window="wide = window.matchMedia('(min-width: 64rem)').matches"
         x-on:keydown.escape.window="if (!wide) {{ $close }}">
        <div x-cloak x-show="{{ $overlayOpen }}" x-on:click="{{ $close }}"
             class="fixed inset-0 z-30 bg-ink/40 lg:hidden print:hidden" aria-hidden="true"></div>
@else
    <div {{ $backdropAttributes->class([
        'fixed inset-0 flex items-end bg-ink/40',
        'z-30 justify-center md:items-center' => ! $dock,
    ]) }}
         @if ($wireClose) wire:click.self="{{ $wireClose }}" x-data
         @else x-on:click.self="{{ $close }}"
         @endif
         x-on:keydown.escape.window="{{ $close }}">
@endif
        <{{ $tag }} {{ $attributes->class([
            'w-full rounded-t-[26px] bg-surface',
            'shadow-[0_-10px_30px_rgba(30,42,28,.18)]' => ! $sticky,
            'space-y-2 p-4 pb-[max(1.5rem,env(safe-area-inset-bottom))] md:rounded-2xl' => $dock,
            'max-w-md space-y-3 overflow-y-auto p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))] md:rounded-2xl' => ! $dock && ! $sticky,
            'fixed inset-x-0 bottom-0 z-30 max-h-[90dvh] min-w-0 space-y-3 overflow-y-auto p-4 pb-[max(1rem,env(safe-area-inset-bottom))] ring-1 ring-line max-lg:shadow-[0_-10px_30px_rgba(30,42,28,.18)] lg:sticky lg:top-3.5 lg:z-auto lg:max-h-[calc(100dvh-1.75rem)] lg:rounded-2xl print:hidden' => $sticky,
        ]) }}
            @if ($sticky)
                x-cloak x-show="{{ $open }} || wide"
                x-bind:role="wide ? null : 'dialog'" x-bind:aria-modal="wide ? null : 'true'"
            @else
                role="dialog" aria-modal="true"
            @endif
            x-trap.inert.noscroll="{{ $trap }}">
            <div @class(['mx-auto h-1 w-9 rounded-full bg-line', 'lg:hidden' => $sticky, 'mb-3' => $dock, 'md:hidden' => ! $sticky && ! $dock]) aria-hidden="true"></div>
            {{ $slot }}
        </{{ $tag }}>
    </div>
