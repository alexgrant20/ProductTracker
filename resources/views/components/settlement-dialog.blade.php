@props(['sale', 'method'])

@if ($sale)
    <x-shop-dialog close="closeSettlement" action="settleSale" title="Settle sale">
        <p class="font-semibold">Balance due {{ idr($sale->balance_due) }}</p>
        <x-payment-methods field="settlementMethod" :method="$method" />
    </x-shop-dialog>
@endif
