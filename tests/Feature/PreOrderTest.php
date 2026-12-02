<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OptionGroup;
use App\Models\PreOrder;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PreOrderTest extends TestCase
{
    use RefreshDatabase;

    private function product(): ProductVariant
    {
        return Product::create(['name' => 'Bread'])->variants()->create(['price' => 15000, 'cost_price' => 6000, 'stock' => 3]);
    }

    public function test_variant_price_includes_default_option_and_pickup_uses_current_cost(): void
    {
        $product = Product::create(['name' => 'Milk Coffee']);
        $variant = $product->variants()->create(['name' => '1 L', 'price' => 12000, 'cost_price' => 5000, 'stock' => 3]);
        $group = OptionGroup::create(['name' => 'Sugar level']);
        $group->options()->create(['name' => 'Normal', 'extra_price' => 2000, 'is_default' => true]);
        $product->optionGroups()->attach($group);
        $order = PreOrder::place(Customer::factory()->create()->id, [
            ['variant_id' => $variant->id, 'option_ids' => [], 'qty' => 2],
        ], today()->toDateString(), null, null);
        $variant->update(['price' => 25000, 'cost_price' => 6000]);
        $item = $order->pickUp('cash')->items()->sole();
        $this->assertSame(14000, $item->price);
        $this->assertSame(16000, $item->profit);
        $this->assertSame('Sugar level: Normal', $item->options);
        $this->assertSame(1, $variant->fresh()->stock);
    }

    public function test_deleted_option_blocks_pickup_and_keeps_the_snapshot(): void
    {
        $variant = $this->product();
        $group = OptionGroup::create(['name' => 'Sugar level']);
        $option = $group->options()->create(['name' => 'Normal', 'is_default' => true]);
        $variant->product->optionGroups()->attach($group);
        $order = PreOrder::place(Customer::factory()->create()->id, [
            ['variant_id' => $variant->id, 'option_ids' => [$option->id], 'qty' => 1],
        ], today()->toDateString(), null, null);
        $option->delete();
        try {
            $order->pickUp('cash');
            $this->fail('Pickup accepted a deleted option.');
        } catch (ValidationException $exception) {
            $this->assertSame(['cart' => ['Product was deleted, edit the pre-order.']], $exception->errors());
        }
        $this->assertSame('Sugar level: Normal', $order->items()->sole()->options);
        $this->assertSame('open', $order->fresh()->status);
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_placement_and_inline_customer_validation(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();
        $cashier = Livewire::test('pages::cashier')->set('mode', 'pre-order')->call('add', $product->product_id)
            ->set('pickupDate', today()->subDay()->toDateString())->call('save')->assertHasErrors(['customerId', 'pickupDate'])
            ->set('pickupDate', today()->toDateString())->set('customerSearch', 'Alex')->call('addCustomer')
            ->set('deposit', 1000)->set('depositMethod', '')->call('save')->assertHasErrors('depositMethod')
            ->set('depositMethod', 'cash')->set('deposit', 16000)->call('save')->assertHasErrors('deposit')
            ->set('deposit', 1000)->call('save')->assertHasNoErrors();
        $this->assertSame('Alex', PreOrder::sole()->customer->name);
        $this->assertSame(3, $product->fresh()->stock);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_edit_and_pickup_use_locked_prices_and_current_cost(): void
    {
        $product = $this->product();
        $new = $this->product();
        $order = PreOrder::place(Customer::factory()->create()->id, [['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1]], today()->toDateString(), null, null, 1000, 'cash');
        $product->update(['price' => 19000, 'cost_price' => 9000]);
        $new->update(['price' => 20000]);
        $order->revise([['variant_id' => $product->id, 'option_ids' => [], 'qty' => 2], ['variant_id' => $new->id, 'option_ids' => [], 'qty' => 1]], today()->toDateString(), null, null);
        $sale = $order->pickUp(null);
        $this->assertSame(50000, $sale->total);
        $this->assertSame(49000, $sale->balance_due);
        $this->assertSame(12000, $sale->items()->where('product_variant_id', $product->id)->sole()->profit);
        $sale->settle('transfer');
        $this->assertNotNull($sale->settled_at);
        try {
            $sale->settle('cash');
            $this->fail('Sale was settled twice.');
        } catch (ValidationException) {
            $this->assertSame('transfer', $sale->fresh()->payment_method->value);
        }
        $this->assertSame(1, $product->fresh()->stock);
        $sale->cancel();
        $this->assertSame('open', $order->fresh()->status);
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_failed_pickup_is_atomic(): void
    {
        $product = $this->product();
        $missing = $this->product();
        $order = PreOrder::place(Customer::factory()->create()->id, [['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1], ['variant_id' => $missing->id, 'option_ids' => [], 'qty' => 4]], today()->toDateString(), null, null);
        foreach (['stock.'.$missing->id, 'cart'] as $field) {
            try {
                $order->pickUp('cash');
                $this->fail('Invalid pickup was saved.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
            $this->assertSame(3, $product->fresh()->stock);
            $this->assertSame('open', $order->fresh()->status);
            $this->assertDatabaseCount('sales', 0);
            $missing->delete();
        }
    }

    public function test_edit_cannot_cut_total_below_deposit_and_cancel_can_keep_or_refund(): void
    {
        $product = $this->product();
        $order = PreOrder::place(Customer::factory()->create()->id, [['variant_id' => $product->id, 'option_ids' => [], 'qty' => 2]], today()->toDateString(), null, null, 20000, 'qris');
        try {
            $order->revise([['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1]], today()->toDateString(), null, null);
            $this->fail('Edit reduced total below the deposit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('deposit', $exception->errors());
        }
        $order->cancel(true);
        $sale = Sale::sole();
        $this->assertSame(20000, $sale->total);
        $this->assertSame(20000, $sale->items()->sole()->profit);
        $this->assertSame(3, $product->fresh()->stock);
        $sale->cancel();
        $this->assertSame('open', $order->fresh()->status);
        $order->cancel(false);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_paid_pickups_right_now_and_protected_pages(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::factory()->create();
        $product = $this->product();
        $date = today()->toDateString();
        $prepaid = PreOrder::place($customer->id, [['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1]], $date, null, null, 15000, 'cash')->pickUp(null);
        $this->assertNotNull($prepaid->settled_at);
        $this->assertNull($prepaid->payment_method);
        $paid = PreOrder::place($customer->id, [['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1]], $date, null, null, 1000, 'cash')->pickUp('qris');
        $this->assertNotNull($paid->settled_at);
        $this->assertSame('qris', $paid->payment_method->value);
        $order = PreOrder::place($customer->id, [['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1]], $date, null, null, 5000, 'cash');
        Livewire::test('pages::cashier')->call('add', $product->product_id)->set('payLater', true)->call('save')->assertHasErrors('customerId');
        Sale::checkout([['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1]], now()->toDateTimeString(), null, null, $customer->id);
        Livewire::test('pages::dashboard')->assertViewHas('depositsHeld', 5000)
            ->assertViewHas('unpaid', 15000)->assertViewHas('pickupsToday', 1);
        Livewire::test('pages::customers')->call('delete', $customer->id)->assertHasErrors('customer');
        $urls = ['/pre-orders', '/pre-orders/'.$order->id, '/customers', '/customers/'.$customer->id, '/sales?unpaid=1', '/sales/'.$prepaid->id, '/cashier?pre_order='.$order->id];
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
        auth()->logout();
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_pickup_dialog_and_settlement_from_history_and_customer_detail(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::factory()->create();
        $product = $this->product();
        $date = today()->toDateString();
        $order = PreOrder::place($customer->id, [['variant_id' => $product->id, 'option_ids' => [], 'qty' => 4]], $date, null, null);

        $page = Livewire::test('pages::pre-orders')->call('openDialog', $order->id, 'pickup');
        $page->call('confirm')->assertHasErrors('stock.'.$product->id)->assertSeeHtml('/products?stock='.$product->id);
        $product->increment('stock', 1);
        $page->set('method', 'later')->call('confirm')->assertHasNoErrors();
        $sale = Sale::sole();
        $page->assertRedirect('/sales/'.$sale->id);
        Livewire::test('pages::sales')->set('unpaid', true)->call('openSettlement', $sale->id)
            ->assertSee('Balance due')->set('settlementMethod', 'qris')->call('settleSale')->assertHasNoErrors()
            ->assertSee('No unpaid sales.');
        $this->assertSame('qris', $sale->fresh()->payment_method->value);

        $product->increment('stock', 1);
        $sale = Sale::checkout([['variant_id' => $product->id, 'option_ids' => [], 'qty' => 1]], now()->toDateTimeString(), null, null, $customer->id);
        Livewire::test('pages::customer', ['customer' => $customer])->call('openSettlement', $sale->id)
            ->assertSee('Balance due')->call('settleSale')->assertHasNoErrors()->assertSee('No unpaid sales.');
        $this->assertSame('cash', $sale->fresh()->payment_method->value);
    }

    public function test_demo_sales_never_extend_past_now(): void
    {
        $this->travelTo(today()->setTime(5, 30));
        config(['app.admin_password' => 'test-password']);
        $this->seed();

        $this->assertFalse(Sale::where('sold_at', '>', now())->exists());
        $this->assertDatabaseCount('pre_orders', 3);
        $this->assertSame(1, Sale::unpaid()->count());
        $this->assertNotNull(Sale::unpaid()->sole()->customer);
    }

    public function test_cart_sheet_opens_when_checkout_fails(): void
    {
        $this->actingAs(User::factory()->create());
        $product = $this->product();

        $cashier = Livewire::test('pages::cashier')
            ->set('mode', 'pre-order')
            ->call('add', $product->product_id);

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $cashier->call('save')
                ->assertHasErrors('customerId')
                ->assertSeeHtml('wire:submit="save"')
                ->assertSeeHtml('x-init="$wire.$interceptMessage(\'save\'')
                ->assertSeeHtml('onMorphed(() => { if ($wire.$errors.any()) cartOpen = true })');
        }
    }
}
