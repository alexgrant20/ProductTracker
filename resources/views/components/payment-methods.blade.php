@props(['field', 'method', 'label' => 'Payment method'])

<fieldset {{ $attributes->class('min-w-0 space-y-1') }}>
    <legend class="text-sm font-extrabold">{{ $label }}</legend>
    <x-segmented :name="$field" :model="$field" :value="$method"
        :options="collect(\App\Enums\PaymentMethod::cases())->mapWithKeys(fn ($payment) => [$payment->value => $payment->label()])->all()" />
    @error($field) <p class="text-sm text-berry-ink">{{ $message }}</p> @enderror
</fieldset>
