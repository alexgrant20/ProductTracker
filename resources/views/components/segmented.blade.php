@props(['options', 'value', 'model'])

<div {{ $attributes->class('inline-flex max-w-full gap-1 rounded-full bg-line p-1') }}>
    @foreach ($options as $option => $text)
        @php
            $selected = (string) $option === (string) $value;
            $classes = \Illuminate\Support\Arr::toCssClasses([
                'flex min-h-9 flex-1 cursor-pointer items-center justify-center rounded-full px-3 py-1 text-xs font-medium whitespace-nowrap',
                'bg-surface text-ink shadow-sm' => $selected,
                'text-muted' => ! $selected,
            ]);
        @endphp

        <label class="{{ $classes }} focus-within-ring focus-within:ring-offset-2">
            <input type="radio" name="{{ $model }}" value="{{ $option }}" wire:model.live="{{ $model }}" class="sr-only" @checked($selected)>
            {{ $text }}
        </label>
    @endforeach
</div>
