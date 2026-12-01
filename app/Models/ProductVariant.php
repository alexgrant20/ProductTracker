<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ProductVariant extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'price', 'cost_price', 'stock'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getLabelAttribute(): string
    {
        return trim(($this->product_label ?? $this->product->name).' '.$this->name);
    }

    public static function lineKey(int $variantId, array $optionIds): string
    {
        sort($optionIds, SORT_NUMERIC);

        return $variantId.'-'.implode('-', $optionIds);
    }

    public static function cartRules(): array
    {
        return [
            'cart' => 'required|array|min:1',
            'cart.*.variant_id' => 'required|integer',
            'cart.*.option_ids' => 'present|array',
            'cart.*.option_ids.*' => 'required|integer|min:1',
            'cart.*.qty' => 'required|integer|min:1|max:100000',
        ];
    }

    public function line(array $optionIds, int $qty): array
    {
        $choices = collect();
        foreach ($this->product->optionGroups as $group) {
            $selected = $group->options->whereIn('id', $optionIds);
            $choice = $selected->count() <= 1 ? ($selected->first() ?? $group->options->firstWhere('is_default', true)) : null;
            if ($choice === null) {
                throw ValidationException::withMessages(['cart' => 'Choose one option per group.']);
            }
            $choices->put($choice->id, [$group->name.': '.$choice->name, $choice->extra_price]);
        }
        if (array_diff($optionIds, $choices->keys()->all())) {
            throw ValidationException::withMessages(['cart' => 'An option is unavailable for this product.']);
        }

        return [
            'product_variant_id' => $this->id,
            'option_ids' => $choices->keys()->sort(SORT_NUMERIC)->values()->all(),
            'product_name' => $this->label,
            'options' => $choices->pluck(0)->implode(', ') ?: null,
            'price' => $this->price + $choices->sum(1),
            'qty' => $qty,
        ];
    }

    public static function cartLines(array $cart, bool $lock = false, array $snapshots = []): array
    {
        validator(['cart' => $cart], self::cartRules())->validate();
        $variants = self::with('product.optionGroups.options')
            ->whereIn('id', array_column($cart, 'variant_id'))->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->get()->keyBy('id');
        $lines = [];
        foreach ($cart as $entry) {
            $variant = $variants->get($entry['variant_id']) ?? throw ValidationException::withMessages([
                'cart' => 'Product was deleted, edit the pre-order.',
            ]);
            $key = self::lineKey($variant->id, $entry['option_ids']);
            if ($snapshots !== []) {
                $line = $snapshots[$key];
                if (Option::whereIn('id', $line['option_ids'])->orderBy('id')->sharedLock()->pluck('id')->count() !== count($line['option_ids'])) {
                    throw ValidationException::withMessages(['cart' => 'Product was deleted, edit the pre-order.']);
                }
            } else {
                $line = $variant->line($entry['option_ids'], $entry['qty']);
                $key = self::lineKey($variant->id, $line['option_ids']);
            }
            $line['qty'] = ($lines[$key]['qty'] ?? 0) + (int) $entry['qty'];
            $lines[$key] = $line;
        }

        return [$variants, $lines];
    }
}
