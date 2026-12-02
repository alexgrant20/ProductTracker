@props(['sale', 'method'])

@if ($sale)
    <x-shop-dialog close="closeSettlement" action="settleSale" title="Settle sale" {{ $attributes }}>
        <p class="font-extrabold tabular-nums">Balance due {{ idr($sale->balance_due) }}</p>
        <x-payment-methods field="settlementMethod" :method="$method" />
    </x-shop-dialog>
@endif
