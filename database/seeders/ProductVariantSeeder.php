<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductVariantSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $product = Product::firstOrCreate(['name' => 'Milk Coffee'], ['category' => 'Drinks']);
        if ($product->variants()->doesntExist()) {
            $product->variants()->createMany([
                ['name' => '250 ml', 'price' => 15000, 'cost_price' => 7000, 'stock' => 500],
                ['name' => '1 L', 'price' => 45000, 'cost_price' => 21000, 'stock' => 20],
            ]);
        }
    }
}
