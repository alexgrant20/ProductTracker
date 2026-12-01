<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Sale extends Model
{
    protected $fillable = ['sold_at', 'payment_method', 'note', 'total', 'customer_id', 'deposit', 'deposit_method', 'settled_at'];

    protected $attributes = ['deposit' => 0];

    protected $casts = [
        'sold_at' => 'datetime',
        'settled_at' => 'datetime',
        'payment_method' => PaymentMethod::class,
        'deposit_method' => PaymentMethod::class,
    ];

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function getBalanceDueAttribute(): int
    {
        return $this->settled_at === null ? $this->total - $this->deposit : 0;
    }

    #[Scope]
    protected function unpaid(Builder $query): void
    {
        $query->whereNull('settled_at');
    }

    /**
     * @param  array<array{variant_id: int, option_ids: int[], qty: int}>  $cart
     * @param  array<string, array{product_variant_id: int, product_name: string, options: ?string, option_ids: int[], price: int}>  $snapshots
     */
    public static function checkout(array $cart, string $soldAt, ?string $method, ?string $note, ?int $customerId = null, array $snapshots = [], int $deposit = 0, ?string $depositMethod = null): self
    {
        validator(compact('cart', 'soldAt', 'method', 'customerId', 'deposit', 'depositMethod', 'note'), [
            'soldAt' => 'required|date|before_or_equal:now',
            'method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'customerId' => [$method === null ? 'required' : 'nullable', 'exists:customers,id'],
            'deposit' => 'integer|min:0',
            'depositMethod' => [$deposit > 0 ? 'required' : 'nullable', Rule::enum(PaymentMethod::class)],
            'note' => 'nullable|string|max:255',
        ])->validate();

        return DB::transaction(function () use ($cart, $soldAt, $method, $note, $customerId, $snapshots, $deposit, $depositMethod) {
            [$variants, $lines] = ProductVariant::cartLines($cart, true, $snapshots);
            $quantities = [];
            $items = [];
            $total = 0;
            $shortStock = [];
            foreach ($lines as $line) {
                $id = $line['product_variant_id'];
                $qty = $line['qty'];
                $variant = $variants[$id];
                $quantities[$id] = ($quantities[$id] ?? 0) + $qty;
                unset($line['option_ids']);
                $line['cost_price'] = $variant->cost_price;
                $line['subtotal'] = $line['price'] * $qty;
                $line['profit'] = ($line['price'] - $line['cost_price']) * $qty;
                $items[] = $line;
                $total += $line['subtotal'];
            }
            foreach ($variants as $id => $variant) {
                if ($variant->stock < $quantities[$id]) {
                    $message = "Insufficient stock for {$variant->label}.";
                    if ($snapshots === []) {
                        throw ValidationException::withMessages(['cart' => $message]);
                    }
                    $shortStock['stock.'.$id] = $message;
                }
            }
            if ($shortStock !== []) {
                throw ValidationException::withMessages($shortStock);
            }
            if ($deposit > $total) {
                throw ValidationException::withMessages(['deposit' => 'Deposit cannot exceed the total.']);
            }
            foreach ($variants as $id => $variant) {
                $variant->decrement('stock', $quantities[$id]);
            }

            $sale = self::create([
                'sold_at' => $soldAt,
                'payment_method' => $method,
                'settled_at' => $method !== null || ($snapshots !== [] && $deposit === $total) ? $soldAt : null,
                'note' => $note,
                'total' => $total,
                'customer_id' => $customerId,
                'deposit' => $deposit,
                'deposit_method' => $deposit > 0 ? $depositMethod : null,
            ]);
            $sale->items()->createMany($items);

            return $sale;
        }, 3);
    }

    public function settle(string $method): void
    {
        validator(['settlementMethod' => $method], ['settlementMethod' => ['required', Rule::enum(PaymentMethod::class)]])->validate();

        $updated = self::whereKey($this->id)->unpaid()->update(['payment_method' => $method, 'settled_at' => now()]);
        if (! $updated) {
            throw ValidationException::withMessages(['settlementMethod' => 'This sale has already been settled or deleted.']);
        }
        $this->refresh();
    }

    public function cancel(): void
    {
        DB::transaction(function () {
            $sale = self::lockForUpdate()->find($this->id);
            if ($sale === null) {
                return;
            }
            foreach ($sale->items()->whereNotNull('product_variant_id')->orderBy('product_variant_id')->get() as $item) {
                ProductVariant::whereKey($item->product_variant_id)->increment('stock', $item->qty);
            }
            PreOrder::where('sale_id', $sale->id)->update(['status' => 'open', 'sale_id' => null, 'cancelled_at' => null]);
            $sale->delete();
        }, 3);
    }
}
