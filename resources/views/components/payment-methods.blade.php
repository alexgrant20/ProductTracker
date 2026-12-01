@props(['field', 'method', 'label' => 'Payment method'])

<fieldset class="space-y-1">
    <legend class="text-sm font-medium">{{ $label }}</legend>
    <div class="flex flex-wrap gap-2">
        @foreach (\App\Enums\PaymentMethod::cases() as $payment)
            <label @class(['chip cursor-pointer focus-within:ring-2 focus-within:ring-emerald-600', 'chip-on' => $method === $payment->value])>
                <input type="radio" name="{{ $field }}" wire:model.live="{{ $field }}" value="{{ $payment->value }}" class="sr-only">
                {{ $payment->label() }}
            </label>
        @endforeach
    </div>
    @error($field) <p class="text-sm text-rose-600">{{ $message }}</p> @enderror
</fieldset>
