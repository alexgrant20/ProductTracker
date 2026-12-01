<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Option extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['name', 'extra_price', 'is_default'];

    protected $casts = ['is_default' => 'boolean', 'extra_price' => 'integer'];
}
