<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PreOrder extends Model
{
    use HasFactory;

    protected $fillable = ['customer_id', 'pickup_date', 'pickup_time', 'note', 'total', 'deposit', 'deposit_method', 'deposit_paid_at', 'status', 'cancelled_at', 'sale_id'];

    protected $casts = [
        'pickup_date' => 'date',
        'deposit_method' => PaymentMethod::class,
        'deposit_paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PreOrderItem::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    #[Scope]
    protected function pickupOrder(Builder $query): void
    {
        $query->orderBy('pickup_date')->orderByRaw('pickup_time IS NULL')->orderBy('pickup_time')->orderBy('id');
    }

    /** @param array<array{variant_id: int, option_ids: int[], qty: int}> $cart */
    public static function place(int $customerId, array $cart, string $date, ?string $time, ?string $note, int $deposit = 0, ?string $method = null): self
    {
        validator(['customerId' => $customerId, 'deposit' => $deposit, 'depositMethod' => $method], [
            'customerId' => 'required|exists:customers,id',
            'deposit' => 'integer|min:0',
            'depositMethod' => [$deposit > 0 ? 'required' : 'nullable', Rule::enum(PaymentMethod::class)],
        ])->validate();

        return DB::transaction(function () use ($customerId, $cart, $date, $time, $note, $deposit, $method) {
            $order = new self([
                'customer_id' => $customerId,
                'deposit' => $deposit,
                'deposit_method' => $deposit > 0 ? $method : null,
                'deposit_paid_at' => $deposit > 0 ? now() : null,
                'status' => 'open',
            ]);
            $order->saveCart($cart, $date, $time, $note);

            return $order;
        }, 3);
    }

    /** @param array<array{variant_id: int, option_ids: int[], qty: int}> $cart */
    public function revise(array $cart, string $date, ?string $time, ?string $note): void
    {
        DB::transaction(function () use ($cart, $date, $time, $note) {
            $order = $this->lockedOpenOrder();
            $order->saveCart($cart, $date, $time, $note);
        }, 3);
        $this->refresh();
    }

    /** @param array<array{variant_id: int, option_ids: int[], qty: int}> $cart */
    private function saveCart(array $cart, string $date, ?string $time, ?string $note): void
    {
        validator(['cart' => $cart, 'pickupDate' => $date, 'pickupTime' => $time, 'note' => $note], [
            'pickupDate' => ['required', 'date_format:Y-m-d', ...($this->exists ? [] : ['after_or_equal:today'])],
            'pickupTime' => 'nullable|date_format:H:i',
            'note' => 'nullable|string|max:255',
        ])->validate();

        [, $lines] = ProductVariant::cartLines($cart);
        $existing = $this->exists ? $this->items()->whereNotNull('product_variant_id')->get()
            ->keyBy(fn (PreOrderItem $item) => ProductVariant::lineKey($item->product_variant_id, $item->option_ids)) : collect();
        $items = [];
        foreach ($lines as $key => $line) {
            if ($previous = $existing->get($key)) {
                $line = array_replace($line, $previous->only('price', 'product_name', 'options'));
            }
            $line['subtotal'] = $line['price'] * $line['qty'];
            $items[] = $line;
        }
        $total = array_sum(array_column($items, 'subtotal'));
        if ($this->deposit > $total) {
            throw ValidationException::withMessages(['deposit' => 'Total cannot be lower than the deposit.']);
        }

        $this->fill(['pickup_date' => $date, 'pickup_time' => $time, 'note' => $note, 'total' => $total])->save();
        $this->items()->delete();
        $this->items()->createMany($items);
    }

    public function pickUp(?string $method): Sale
    {
        $sale = DB::transaction(function () use ($method) {
            $order = $this->lockedOpenOrder();
            $items = $order->items()->get();
            if ($items->contains(fn (PreOrderItem $item) => $item->product_variant_id === null)) {
                throw ValidationException::withMessages(['cart' => 'Product was deleted, edit the pre-order.']);
            }
            $sale = Sale::checkout(
                $items->map(fn (PreOrderItem $item) => [
                    'variant_id' => $item->product_variant_id, 'option_ids' => $item->option_ids, 'qty' => $item->qty,
                ])->all(),
                now()->toDateTimeString(),
                $order->deposit === $order->total ? null : $method,
                $order->note,
                $order->customer_id,
                $items->mapWithKeys(fn (PreOrderItem $item) => [
                    ProductVariant::lineKey($item->product_variant_id, $item->option_ids) => $item->only('product_variant_id', 'product_name', 'option_ids', 'options', 'price'),
                ])->all(),
                $order->deposit,
                $order->deposit_method?->value,
            );
            $order->update(['status' => 'picked_up', 'sale_id' => $sale->id]);

            return $sale;
        }, 3);
        $this->refresh();

        return $sale;
    }

    public function cancel(bool $keepDeposit): void
    {
        DB::transaction(function () use ($keepDeposit) {
            $order = $this->lockedOpenOrder();
            $cancelledAt = now();
            $sale = null;
            if ($keepDeposit && $order->deposit > 0) {
                $sale = Sale::create([
                    'customer_id' => $order->customer_id,
                    'sold_at' => $cancelledAt,
                    'settled_at' => $cancelledAt,
                    'total' => $order->deposit,
                    'deposit' => $order->deposit,
                    'deposit_method' => $order->deposit_method,
                    'payment_method' => $order->deposit_method,
                ]);
                $sale->items()->create([
                    'product_name' => 'Forfeited deposit',
                    'price' => $order->deposit,
                    'cost_price' => 0,
                    'qty' => 1,
                    'subtotal' => $order->deposit,
                    'profit' => $order->deposit,
                ]);
            }
            $order->update(['status' => 'cancelled', 'cancelled_at' => $cancelledAt, 'sale_id' => $sale?->id]);
        }, 3);
        $this->refresh();
    }

    private function lockedOpenOrder(): self
    {
        $order = self::lockForUpdate()->findOrFail($this->id);
        if ($order->status !== 'open') {
            throw ValidationException::withMessages(['preOrder' => 'This pre-order is no longer open.']);
        }

        return $order;
    }
}
