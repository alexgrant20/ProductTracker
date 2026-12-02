@props(['name', 'options', 'value', 'model', 'buttons' => false])

<div {{ $attributes->class('inline-flex max-w-full gap-1 rounded-full bg-line p-1') }}>
    @foreach ($options as $option => $text)
        @php
            $selected = (string) $option === (string) $value;
            $classes = \Illuminate\Support\Arr::toCssClasses([
                'flex min-h-9 flex-1 cursor-pointer items-center justify-center rounded-full px-3 py-1 text-xs font-extrabold whitespace-nowrap',
                'bg-ink text-panel' => $selected,
                'text-muted' => ! $selected,
            ]);
        @endphp

        @if ($buttons)
            <button type="button" wire:click="$set('{{ $model }}', @js($option))" aria-pressed="{{ $selected ? 'true' : 'false' }}"
                class="{{ $classes }} focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-moss focus-visible:ring-offset-2">{{ $text }}</button>
        @else
            <label class="{{ $classes }} focus-within:ring-2 focus-within:ring-moss focus-within:ring-offset-2">
                <input type="radio" name="{{ $name }}" value="{{ $option }}" wire:model.live="{{ $model }}" class="sr-only" @checked($selected)>
                {{ $text }}
            </label>
        @endif
    @endforeach
</div>
