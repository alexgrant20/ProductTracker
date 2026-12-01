<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\OptionGroup;
use App\Models\PreOrder;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('app.admin_password');
        if ($password === null || $password === '') {
            throw new RuntimeException('Set ADMIN_PASSWORD before running the seeder.');
        }

        User::updateOrCreate(
            ['email' => config('app.admin_email')],
            ['name' => 'Owner', 'password' => $password],
        );

        // demo data: run `php artisan db:seed` on an empty database only
        if (Product::exists()) {
            return;
        }

        $this->call(OptionGroupSeeder::class);
        $sugar = OptionGroup::where('name', 'Sugar level')->sole();

        $products = collect([
            ['Milk Coffee', 'Drinks', 7000, 15000],
            ['Iced Tea', 'Drinks', 2000, 5000],
            ['Orange Juice', 'Drinks', 6000, 12000],
            ['Fried Rice', 'Food', 10000, 18000],
            ['Chicken Noodles', 'Food', 8000, 15000],
            ['Toast', 'Food', 6000, 12000],
            ['Chips', 'Snacks', 3000, 6000],
            ['Sugar (1 kg)', 'Groceries', 15000, 18000],
        ])->map(function (array $data) use ($sugar) {
            [$name, $category, $cost, $price] = $data;
            $product = Product::create(compact('name', 'category'));
            $sizes = in_array($name, ['Milk Coffee', 'Iced Tea'], true);
            if ($category === 'Drinks') {
                $product->optionGroups()->attach($sugar);
            }
            if ($sizes) {
                $product->variants()->create(['name' => '1 L', 'price' => $price * 3, 'cost_price' => $cost * 3, 'stock' => 20]);
            }

            return $product->variants()->create(['name' => $sizes ? '250 ml' : null, 'cost_price' => $cost, 'price' => $price, 'stock' => 500]);
        });

        $methods = PaymentMethod::cases();
        for ($day = 29; $day >= 0; $day--) {
            foreach (range(1, rand(3, 10)) as $_) {
                $cart = $products->random(rand(1, 3))->map(fn ($p) => ['variant_id' => $p->id, 'option_ids' => [], 'qty' => rand(1, 3)])->all();
                $saleTime = now()->subDays($day)->setTime(rand(8, 20), rand(0, 59));
                $soldAt = $saleTime->min(now())->toDateTimeString();
                Sale::checkout($cart, $soldAt, $methods[array_rand($methods)]->value, null);
            }
        }

        $customers = collect(['Alex', 'Jamie', 'Sam'])->map(fn (string $name) => Customer::create(['name' => $name]));
        $demoProduct = $products->first();
        $cart = [['variant_id' => $demoProduct->id, 'option_ids' => [], 'qty' => 2]];
        $today = today()->toDateString();
        $overdue = PreOrder::place($customers[0]->id, $cart, $today, null, null);
        $overdue->forceFill(['pickup_date' => today()->subDay(), 'created_at' => today()->subDays(2)])->save();
        PreOrder::place($customers[1]->id, $cart, $today, '15:30', null, 10000, 'cash');
        PreOrder::place($customers[2]->id, $cart, today()->addDays(2)->toDateString(), '11:00', null, $demoProduct->price * 2, 'transfer');
        Sale::checkout($cart, now()->subHour()->toDateTimeString(), null, null, $customers[0]->id);

        Product::where('name', 'Sugar (1 kg)')->firstOrFail()->variants()->update(['stock' => 3]);
        Product::where('name', 'Chips')->firstOrFail()->variants()->update(['stock' => 0]);
    }
}
