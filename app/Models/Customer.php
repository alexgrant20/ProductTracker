<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Customer extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'phone'];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function preOrders(): HasMany
    {
        return $this->hasMany(PreOrder::class);
    }

    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        $pattern = '%'.trim($search).'%';
        $query->where(fn (Builder $query) => $query->where('name', 'like', $pattern)->orWhere('phone', 'like', $pattern));
    }

    public function deleteWithoutHistory(): void
    {
        DB::transaction(function () {
            $customer = self::lockForUpdate()->findOrFail($this->id);
            if ($customer->sales()->exists() || $customer->preOrders()->exists()) {
                throw ValidationException::withMessages(['customer' => 'Customers with pre-orders or sales cannot be deleted.']);
            }
            $customer->delete();
        }, 3);
    }
}
