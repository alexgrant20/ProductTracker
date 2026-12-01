<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\PreOrder;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class PreOrderFactory extends Factory
{
    public function definition(): array
    {
        return ['customer_id' => Customer::factory(), 'pickup_date' => today(), 'total' => 15000, 'deposit' => 0, 'status' => 'open'];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (PreOrder $order): void {
            $product = Product::create(['name' => 'Bread'])->variants()->create(['price' => $order->total, 'cost_price' => 5000, 'stock' => 10]);
            $order->items()->create([
                'product_variant_id' => $product->id,
                'option_ids' => [],
                'product_name' => $product->label,
                'price' => $product->price,
                'qty' => 1,
                'subtotal' => $product->price,
            ]);
        });
    }
}
