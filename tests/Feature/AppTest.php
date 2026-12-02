<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

// Test IDs (TC-xx) match docs/TEST-CASES.md
class AppTest extends TestCase
{
    use RefreshDatabase;

    private function login(): User
    {
        $user = User::create(['name' => 'Owner', 'email' => 'admin@test.id', 'password' => 'test-password']);
        $this->actingAs($user);

        return $user;
    }

    private function product(array $attrs = []): ProductVariant
    {
        $product = Product::create(['name' => $attrs['name'] ?? 'Coffee', 'category' => $attrs['category'] ?? 'Drinks']);

        return $product->variants()->create(Arr::except($attrs, ['name', 'category']) + ['cost_price' => 7000, 'price' => 15000, 'stock' => 10]);
    }

    public function test_variant_lines_share_stock_and_snapshot_options_on_receipt(): void
    {
        $this->login();
        $variant = $this->product(['name' => 'Milk Coffee', 'stock' => 3]);
        $variant->update(['name' => '1 L']);
        $other = $variant->product->variants()->create(['name' => '250 ml', 'price' => 6000, 'stock' => 10]);
        $group = OptionGroup::create(['name' => 'Sugar level']);
        $normal = $group->options()->create(['name' => 'Normal', 'is_default' => true]);
        $low = $group->options()->create(['name' => 'Low', 'extra_price' => 1000]);
        $variant->product->optionGroups()->attach($group);
        $cart = [
            ['variant_id' => $variant->id, 'option_ids' => [], 'qty' => 2],
            ['variant_id' => $variant->id, 'option_ids' => [$low->id], 'qty' => 2],
        ];
        try {
            Sale::checkout($cart, now()->toDateTimeString(), 'cash', null);
            $this->fail('Both option lines drew from the same stock.');
        } catch (ValidationException $exception) {
            $this->assertSame(['cart' => ['Insufficient stock for Milk Coffee 1 L.']], $exception->errors());
        }
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
        $this->assertSame(3, $variant->fresh()->stock);

        $cart[1]['qty'] = 1;
        $cart[] = ['variant_id' => $other->id, 'option_ids' => [$normal->id], 'qty' => 1];
        $sale = Sale::checkout($cart, now()->toDateTimeString(), 'cash', null);
        $this->assertSame(0, $variant->fresh()->stock);
        $this->assertSame(9, $other->fresh()->stock);
        $line = $sale->items()->where('options', 'Sugar level: Low')->sole();
        $this->assertSame(16000, $line->price);
        $this->assertSame(9000, $line->profit);
        $this->get('/sales/'.$sale->id)->assertOk()->assertSee('Sugar level: Low')->assertSee('Milk Coffee 1 L');
        Livewire::test('pages::dashboard')
            ->assertViewHas('top', fn ($rows) => $rows->pluck('product_name')->all() === ['Milk Coffee 1 L', 'Milk Coffee 250 ml'])
            ->assertViewHas('lowStock', fn ($rows) => $rows->pluck('label')->all() === ['Milk Coffee 1 L']);
        $sale->cancel();
        $this->assertSame(3, $variant->fresh()->stock);
        $this->assertSame(10, $other->fresh()->stock);
    }

    public function test_catalog_prevents_removing_last_size_and_requires_one_default(): void
    {
        $this->login();
        $variant = $this->product();
        Livewire::test('pages::products')->call('edit', $variant->product_id)
            ->call('removeSize', 0)->assertCount('variants', 1)
            ->set('variants', [])->call('save')->assertHasErrors('variants');
        $this->assertDatabaseCount('product_variants', 1);

        Livewire::test('pages::options')->call('open')->set('name', 'Sugar level')
            ->set('rows.0.name', 'Normal')->call('addOption')->set('rows.1.name', 'Low')
            ->set('defaultRow', null)->call('save')->assertHasErrors('defaultRow')
            ->set('defaultRow', 1)->call('save')->assertHasNoErrors();
        $group = OptionGroup::sole();
        $this->assertSame(['Low'], $group->options()->where('is_default', true)->pluck('name')->all());
        $variant->product->optionGroups()->attach($group);
        Livewire::test('pages::options')->call('delete', $group->id)->assertHasErrors('delete');
        $this->assertDatabaseCount('option_groups', 1);
    }

    public function test_cashier_picker_merges_matching_options_and_keeps_other_choices_separate(): void
    {
        $this->login();
        $variant = $this->product();
        $variant->update(['name' => '250 ml']);
        $variant->product->variants()->create(['name' => '1 L', 'price' => 30000, 'stock' => 0]);
        $group = OptionGroup::create(['name' => 'Sugar level']);
        $normal = $group->options()->create(['name' => 'Normal', 'is_default' => true]);
        $low = $group->options()->create(['name' => 'Low', 'extra_price' => 2000]);
        $variant->product->optionGroups()->attach($group);
        Livewire::test('pages::cashier')->call('add', $variant->product_id)
            ->assertSet('pickerVariantId', $variant->id)->assertSet('pickerOptions.'.$group->id, $normal->id)
            ->call('addPicked')->call('add', $variant->product_id)->call('addPicked')
            ->assertSet('cart.'.$variant->id.'-'.$normal->id.'.qty', 2)
            ->call('add', $variant->product_id)->set('pickerOptions.'.$group->id, $low->id)
            ->call('addPicked')->assertCount('cart', 2)->assertViewHas('total', 47000)
            ->assertSee('Sugar level: Low');
    }

    public function test_cashier_mode_renders_the_livewire_radio_selection(): void
    {
        $this->login();

        $cashier = Livewire::test('pages::cashier')
            ->assertSeeHtml('aria-label="Cashier mode"')
            ->set('mode', 'pre-order')
            ->assertSee('Pickup date');

        $this->assertMatchesRegularExpression(
            '~<input\b(?=[^>]*name="mode")(?=[^>]*value="pre-order")(?=[^>]*wire:model\.live="mode")[^>]*\bchecked\b~',
            $cashier->html(),
        );
    }

    public function test_cashier_cart_keeps_its_category_icon_when_the_catalog_is_filtered(): void
    {
        $this->login();
        $variant = $this->product(['category' => 'Bread']);
        $key = ProductVariant::lineKey($variant->id, []);

        $cashier = Livewire::test('pages::cashier')
            ->call('add', $variant->product_id)
            ->set('category', 'Drinks')
            ->assertDontSeeHtml('wire:key="p-'.$variant->product_id.'"');

        $this->assertMatchesRegularExpression(
            '~wire:key="c-'.preg_quote($key, '~').'"[^>]*>\s*<span\b[^>]*aria-hidden="true"[^>]*>(?:\s|<!--.*?-->)*<svg\b~',
            $cashier->html(),
        );
    }

    public function test_tc01_guest_is_redirected_to_login(): void
    {
        foreach (['/', '/cashier', '/sales', '/products'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_tc02_login_success_and_wrong_password(): void
    {
        User::create(['name' => 'Owner', 'email' => 'admin@test.id', 'password' => 'test-password']);

        Livewire::test('pages::login')->set('email', 'admin@test.id')->set('password', 'wrong-password')
            ->call('login')->assertHasErrors('email');
        $this->assertGuest();

        Livewire::test('pages::login')->set('email', 'admin@test.id')->set('password', 'test-password')
            ->call('login')->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_tc03_all_pages_render_for_logged_in_user(): void
    {
        $this->login();
        $sale = Sale::checkout([['variant_id' => $this->product()->id, 'option_ids' => [], 'qty' => 1]], now()->toDateTimeString(), 'cash', null);

        foreach (['/', '/cashier', '/sales', '/products', '/options', "/sales/{$sale->id}", '/products?stock=1'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_tc04_create_product_with_validation(): void
    {
        $this->login();

        Livewire::test('pages::products')->call('create')->set('name', '')->set('variants.0.price', -1)
            ->call('save')->assertHasErrors(['name', 'variants.0.price', 'variants.0.cost_price', 'variants.0.stock']);

        Livewire::test('pages::products')->call('create')
            ->set('name', 'Tea')->set('category', ' Drinks ')->set('variants.0.cost_price', 2000)->set('variants.0.price', 5000)->set('variants.0.stock', 20)
            ->call('save')->assertHasNoErrors()->assertSet('showForm', false);

        $this->assertDatabaseHas('products', ['name' => 'Tea', 'category' => 'Drinks']);
        $this->assertDatabaseHas('product_variants', ['name' => null, 'price' => 5000, 'cost_price' => 2000, 'stock' => 20]);
    }

    public function test_tc05_edit_product_and_add_stock(): void
    {
        $this->login();
        $p = $this->product();

        Livewire::test('pages::products')->call('edit', $p->product_id)->assertSet('name', 'Coffee')
            ->set('variants.0.price', 16000)->call('save')->assertHasNoErrors();
        Livewire::test('pages::products')->call('openStock', $p->id)->set('addQty', 0)
            ->call('addStock')->assertHasErrors('addQty');
        Livewire::test('pages::products')->call('openStock', $p->id)->set('addQty', 5)
            ->call('addStock')->assertHasNoErrors()->assertSet('stockId', null);

        $this->assertSame(16000, $p->fresh()->price);
        $this->assertSame(15, $p->fresh()->stock);
    }

    public function test_tc06_checkout_reduces_stock_and_snapshots_prices(): void
    {
        $this->login();
        $coffee = $this->product();
        $bread = $this->product(['name' => 'Bread', 'category' => 'Food', 'cost_price' => 6000, 'price' => 12000, 'stock' => 5]);

        $c = Livewire::test('pages::cashier')
            ->call('add', $coffee->product_id)->call('add', $coffee->product_id)->call('add', $bread->product_id)
            ->assertSetStrict('cart.'.$coffee->id.'-.qty', 2)
            ->set('method', 'qris')->set('note', 'Alex')
            ->assertViewHas('total', 42000)
            ->call('save')->assertHasNoErrors();

        $sale = Sale::with('items')->sole();
        $c->assertRedirect('/sales/'.$sale->id);
        $this->assertSame(42000, $sale->total);
        $this->assertSame(PaymentMethod::Qris, $sale->payment_method);
        $this->assertSame('Alex', $sale->note);
        $this->assertCount(2, $sale->items);
        $this->assertSame(8, $coffee->fresh()->stock);
        $this->assertSame(4, $bread->fresh()->stock);

        // later price change must not change the recorded sale
        $coffee->update(['price' => 99000, 'cost_price' => 20000]);
        $this->assertSame(16000, $sale->items()->where('product_variant_id', $coffee->id)->sole()->profit);
        $this->assertSame(15000, $sale->items->firstWhere('product_name', 'Coffee')->fresh()->price);
    }

    public function test_tc07_checkout_rejects_short_stock_and_rolls_back(): void
    {
        $this->login();
        $coffee = $this->product(['stock' => 10]);
        $bread = $this->product(['name' => 'Bread', 'stock' => 1]);

        try {
            Sale::checkout([['variant_id' => $coffee->id, 'option_ids' => [], 'qty' => 2], ['variant_id' => $bread->id, 'option_ids' => [], 'qty' => 3]], now()->toDateTimeString(), 'cash', null);
            $this->fail('Checkout accepted insufficient stock.');
        } catch (ValidationException $exception) {
            $this->assertSame(['cart' => ['Insufficient stock for Bread.']], $exception->errors());
        }

        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $coffee->fresh()->stock); // first item rolled back too
        $this->assertSame(1, $bread->fresh()->stock);
    }

    public function test_tc08_cart_cannot_exceed_stock_and_empty_cart_is_rejected(): void
    {
        $this->login();
        $p = $this->product(['stock' => 2]);

        Livewire::test('pages::cashier')
            ->call('add', $p->product_id)->call('add', $p->product_id)->call('add', $p->product_id)
            ->assertSet('cart', [$p->id.'-' => ['variant_id' => $p->id, 'option_ids' => [], 'qty' => 2]])
            ->call('decrease', $p->id.'-')->call('decrease', $p->id.'-')->assertSet('cart', [])
            ->call('save')->assertHasErrors('cart');
    }

    public function test_tc09_deleting_sale_restores_stock(): void
    {
        $this->login();
        $p = $this->product();
        $sale = Sale::checkout([['variant_id' => $p->id, 'option_ids' => [], 'qty' => 4]], now()->toDateTimeString(), 'cash', null);
        $this->assertSame(6, $p->fresh()->stock);

        Livewire::test('pages::sales')->call('delete', $sale->id)
            ->assertSee('Sale deleted and stock restored.');
        $this->get('/sales')->assertOk()->assertDontSee('Sale deleted');

        $this->assertSame(10, $p->fresh()->stock);
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('sale_items', 0);
    }

    public function test_tc10_deleting_product_keeps_sales_history(): void
    {
        $this->login();
        $p = $this->product();
        $sale = Sale::checkout([['variant_id' => $p->id, 'option_ids' => [], 'qty' => 1]], now()->toDateTimeString(), 'cash', null);

        Livewire::test('pages::products')->call('delete', $p->product_id);

        $item = $sale->items()->sole();
        $this->assertNull($item->product_id);
        $this->assertSame('Coffee', $item->product_name);
        // and deleting that sale afterwards still works
        $sale->load('items')->cancel();
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_tc11_history_filters_by_date(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(12, 0));
        $this->login();
        $p = $this->product();
        Sale::checkout([['variant_id' => $p->id, 'option_ids' => [], 'qty' => 1]], '2026-11-30 10:00:00', 'cash', null);
        Sale::checkout([['variant_id' => $p->id, 'option_ids' => [], 'qty' => 2]], '2026-12-01 09:00:00', 'cash', null);

        Livewire::test('pages::sales')->set('date', '2026-11-30')
            ->assertViewHas('sales', fn ($s) => $s->count() === 1 && $s->first()->total === 15000)
            ->call('shift', 1)->assertSet('date', '2026-12-01')
            ->assertViewHas('sales', fn ($s) => $s->count() === 1 && $s->first()->total === 30000);
    }

    public function test_tc12_dashboard_summary_chart_top_and_low_stock(): void
    {
        $this->travelTo(today()->setTime(12, 0));
        $this->login();
        $coffee = $this->product(['stock' => 100]);                                          // margin 8000
        $tea = $this->product(['name' => 'Tea', 'cost_price' => 6000, 'price' => 5000, 'stock' => 3]); // sold at a loss: -1000
        $sale = Sale::checkout([['variant_id' => $coffee->id, 'option_ids' => [], 'qty' => 2], ['variant_id' => $tea->id, 'option_ids' => [], 'qty' => 1]], today()->setTime(10, 0)->toDateTimeString(), 'cash', null);
        Sale::checkout([['variant_id' => $coffee->id, 'option_ids' => [], 'qty' => 1]], today()->subDays(2)->setTime(10, 0)->toDateTimeString(), 'cash', null);
        Sale::checkout([['variant_id' => $coffee->id, 'option_ids' => [], 'qty' => 5]], today()->subDays(20)->toDateTimeString(), 'cash', null); // outside 7 days

        $this->assertSame(-1000, $sale->items()->where('product_variant_id', $tea->id)->sole()->profit);

        Livewire::test('pages::dashboard')
            ->assertSeeHtmlInOrder(['aria-pressed="true"', '7 days'])
            ->assertViewHas('revenue', 35000 + 15000)
            ->assertViewHas('count', 2)
            ->assertViewHas('profit', 16000 - 1000 + 8000)
            ->assertViewHas('chart', fn ($c) => count($c['dates']) === 7 && end($c['revenue']) === 35000)
            ->assertViewHas('top', fn ($t) => $t->first()->product_name === 'Coffee' && (int) $t->first()->qty === 3)
            ->assertViewHas('lowStock', fn ($l) => $l->pluck('label')->all() === ['Tea']) // stock 3-1=2
            ->call('setPeriod', 'today')->assertViewHas('revenue', 35000)
            ->call('setPeriod', '30')->assertViewHas('revenue', 35000 + 15000 + 75000)
            ->set('from', today()->subDays(20)->toDateString())->set('to', today()->subDays(20)->toDateString())
            ->assertSet('period', 'custom')->assertViewHas('revenue', 75000);
    }

    public function test_tc13_cashier_rejects_a_future_sale_date(): void
    {
        $this->login();
        $product = $this->product();

        Livewire::test('pages::cashier')
            ->call('add', $product->product_id)
            ->set('soldAt', now()->addDay()->format('Y-m-d\TH:i'))
            ->call('save')
            ->assertHasErrors(['soldAt' => 'before_or_equal'])
            ->assertSee('The sale date cannot be in the future.');

        $this->assertDatabaseCount('sales', 0);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_invalid_date_filters_display_errors_and_clear_sales_data(): void
    {
        $this->login();
        Sale::checkout([['variant_id' => $this->product()->id, 'option_ids' => [], 'qty' => 1]], now()->toDateTimeString(), 'cash', null);

        Livewire::test('pages::dashboard')
            ->assertViewHas('count', 1)
            ->set('from', 'invalid')->assertHasErrors('from')
            ->assertSee('The start date field must be a valid date.')->assertViewHas('count', 0)
            ->call('setPeriod', 'today')->assertHasNoErrors()
            ->set('to', today()->subDay()->toDateString())
            ->assertHasErrors('to')->assertSee('The end date field must be a date after or equal to start date.')
            ->assertViewHas('count', 0);

        Livewire::test('pages::sales')
            ->set('date', 'invalid')->assertHasErrors('date')
            ->assertViewHas('sales', fn ($sales) => $sales->isEmpty());

        $this->get('/sales?date=invalid')->assertOk()->assertSee('The date field must be a valid date.');
    }

    public function test_seeder_requires_an_admin_password(): void
    {
        config(['app.admin_password' => '']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Set ADMIN_PASSWORD before running the seeder.');
        $this->seed(DatabaseSeeder::class);
    }
}
