@props(['label' => null, 'name' => null])

@if ($label !== null)
    <label class="block min-w-0">
        <span class="mb-1 block text-xs font-bold text-muted">{{ $label }}</span>
        {{ $slot }}
    </label>
@else
    {{ $slot }}
@endif

@if ($name !== null)
    @error($name)
        <p class="text-sm text-berry-ink">{{ $message }}</p>
    @enderror
@endif
