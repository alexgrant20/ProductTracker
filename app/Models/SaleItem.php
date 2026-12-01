<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_variant_id', 'product_name', 'options', 'price', 'cost_price', 'qty', 'subtotal', 'profit'];
}
