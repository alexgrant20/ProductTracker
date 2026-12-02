@props(['name' => null, 'label' => null])

@if ($label !== null)
    <label class="block min-w-0">
        <span class="mb-1 block text-xs font-bold text-muted">{{ $label }}</span>
@endif

<textarea {{ $attributes->class('w-full min-w-0 rounded-xl bg-surface px-3 py-2.5 text-sm text-ink ring-1 ring-line outline-none focus:ring-2 focus:ring-ink')->merge(['name' => $name]) }}>{{ $slot }}</textarea>

@if ($label !== null)
    </label>
@endif

@if ($name !== null)
    @error($name)
        <p class="text-sm text-berry-ink">{{ $message }}</p>
    @enderror
@endif
