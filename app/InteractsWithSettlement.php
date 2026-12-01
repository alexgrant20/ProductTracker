<?php

namespace App;

use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Livewire\Attributes\Locked;

trait InteractsWithSettlement
{
    #[Locked]
    public ?int $settlementId = null;

    public string $settlementMethod = 'cash';

    protected function salesForSettlement(): HasMany|Builder
    {
        return Sale::query();
    }

    public function openSettlement(int $id): void
    {
        $this->settlementId = $this->salesForSettlement()->unpaid()->findOrFail($id)->id;
        $this->reset('settlementMethod');
        $this->resetValidation('settlementMethod');
    }

    public function closeSettlement(): void
    {
        $this->reset('settlementId');
        $this->resetValidation('settlementMethod');
    }

    public function settleSale(): void
    {
        $this->salesForSettlement()->findOrFail($this->settlementId)->settle($this->settlementMethod);
        $this->closeSettlement();
    }

    protected function settlementSale(): ?Sale
    {
        return $this->settlementId ? $this->salesForSettlement()->find($this->settlementId) : null;
    }
}
