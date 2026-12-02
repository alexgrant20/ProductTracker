@props(['message'])

<div {{ $attributes->class('space-y-3 py-4 text-center') }}>
    <p class="text-sm text-muted">{{ $message }}</p>
    {{ $slot }}
</div>
