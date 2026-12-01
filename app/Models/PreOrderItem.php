<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PreOrderItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_variant_id', 'product_name', 'options', 'option_ids', 'price', 'qty', 'subtotal'];

    protected $casts = ['option_ids' => 'array'];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }
}
