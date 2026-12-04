<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\OptionGroup;
use App\Models\PreOrder;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\User;
use App\Services\OrderParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram' => ['webhook_secret' => 'secret', 'admin_ids' => ['42'], 'bot_token' => 'test']]);
        Http::fake(['https://api.telegram.org/bottest/*' => Http::response(['ok' => true])]);
        Http::preventStrayRequests();
        $this->product = Product::create(['name' => 'Bread'])->variants()->create(['price' => 15000, 'cost_price' => 6000, 'stock' => 3]);
    }

    private function parser(array $changes = [], bool $failed = false): void
    {
        $this->instance(OrderParser::class, new class($failed ? null : array_replace(['type' => 'pre_order', 'customer_name' => 'Bu Sari', 'items' => [['variant_id' => $this->product->id, 'option_ids' => [], 'qty' => 2]], 'pickup_date' => today()->toDateString(), 'pickup_time' => '15:00', 'sale_date' => null, 'deposit' => 5000, 'deposit_method' => 'transfer', 'payment' => null, 'note' => null], $changes)) extends OrderParser
        {
            public function __construct(private ?array $draft) {}

            public function parse(string $text): ?array
            {
                return $this->draft;
            }
        });
    }

    private function send(string $text, int $sender = 42): void
    {
        $this->postJson('/telegram/webhook', ['message' => [
            'from' => ['id' => $sender], 'chat' => ['id' => 99], 'text' => $text,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'secret'])->assertOk();
    }

    private function reply(string $text): void
    {
        $request = Http::recorded()->last()[0];
        $this->assertSame(99, $request['chat_id']);
        $this->assertSame($text, $request['text']);
    }

    public function test_rejects_bad_secret_and_ignores_other_users(): void
    {
        $this->postJson('/telegram/webhook', ['message' => [
            'from' => ['id' => 42], 'chat' => ['id' => 99], 'text' => 'OK',
        ]])->assertForbidden();
        $this->send('OK', 43);
        Http::assertNothingSent();
    }

    public function test_confirms_pre_order_and_creates_customer_only_on_ok(): void
    {
        $this->parser();
        $this->send('Bu Sari pesan dua roti');
        $date = today()->format('D j M Y');
        $this->reply("Pre-order draft\nCustomer: Bu Sari (new customer)\nPickup: $date, 15:00\n- 2 × Bread  Rp 30,000\nTotal Rp 30,000 · Deposit Rp 5,000 (Transfer) · Balance Rp 25,000\nReply OK to save or CANCEL to discard.");
        $this->assertDatabaseCount('customers', 0);
        $this->send('ok');
        $order = PreOrder::sole();
        $this->reply("Saved: Pre-order #{$order->id}\n".route('pre-orders.show', $order));
        $this->assertSame('Bu Sari', $order->customer->name);
        $this->assertSame(5000, $order->deposit);
        $this->assertSame(3, $this->product->fresh()->stock);
        $this->send('OK');
        $this->reply('No draft to save.');
    }

    public function test_variant_and_option_appear_in_the_draft_and_saved_order(): void
    {
        $this->product->product->update(['name' => 'Milk Coffee']);
        $this->product->update(['name' => '1 L', 'price' => 11000]);
        $group = OptionGroup::create(['name' => 'Sugar level']);
        $group->options()->create(['name' => 'Normal', 'is_default' => true]);
        $low = $group->options()->create(['name' => 'Low', 'extra_price' => 1000]);
        $this->product->product->optionGroups()->attach($group);
        $this->parser(['items' => [['variant_id' => $this->product->id, 'option_ids' => [$low->id], 'qty' => 2]]]);

        $this->send('Two large coffees with low sugar');
        Http::assertSent(fn ($request) => str_contains($request['text'], '2 × Milk Coffee 1 L (Sugar level: Low)  Rp 24,000'));
        $this->assertDatabaseCount('pre_orders', 0);
        $this->send('OK');
        $item = PreOrder::sole()->items()->sole();
        $this->assertSame($this->product->id, $item->product_variant_id);
        $this->assertSame([$low->id], $item->option_ids);
        $this->assertSame(12000, $item->price);
    }

    public function test_saves_paid_and_pay_later_sales(): void
    {
        foreach (['cash', 'pay_later'] as $payment) {
            $this->product->refresh()->update(['stock' => 3]);
            $this->parser(['type' => 'sale', 'payment' => $payment, 'deposit' => 0, 'deposit_method' => null]);
            $this->send('Dua roti');
            $this->assertStringContainsString($payment === 'cash' ? 'Paid (Cash)' : 'Pay later', Http::recorded()->last()[0]['text']);
            $this->send('OK');
            $sale = Sale::latest('id')->firstOrFail();
            $this->reply("Saved: Sale #{$sale->id}\n".route('sales.show', $sale));
            $this->assertSame($payment === 'cash' ? 0 : 30000, $sale->balance_due);
            $this->assertSame(1, $this->product->fresh()->stock);
        }
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_can_pick_a_customer_or_create_one(): void
    {
        Customer::factory()->create(['name' => 'Sari A', 'phone' => '0812']);
        $other = Customer::factory()->create(['name' => 'Sari B', 'phone' => '0857']);
        foreach (['2', 'NEW'] as $choice) {
            $this->parser(['customer_name' => 'Sari']);
            $this->send('Sari pesan dua roti');
            $this->reply("Several customers match \"Sari\":\n1. Sari A · 0812\n2. Sari B · 0857\nReply with a number, or NEW to add a new customer.");
            $this->send($choice);
            $this->send('OK');
            $this->assertSame($choice === '2' ? $other->name : 'Sari', PreOrder::latest('id')->firstOrFail()->customer->name);
        }
    }

    public function test_domain_failure_keeps_draft_and_rolls_back_new_customer(): void
    {
        $this->parser(['type' => 'sale', 'payment' => 'cash', 'deposit' => 0, 'deposit_method' => null]);
        $this->send('Dua roti');
        $this->product->update(['stock' => 1]);
        $this->send('OK');
        $this->reply('Insufficient stock for Bread.');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('customers', 0);
        $this->product->refresh()->update(['stock' => 3]);
        $this->send('OK');
        $this->assertDatabaseCount('sales', 1);
    }

    #[DataProvider('invalidDrafts')]
    public function test_other_domain_errors_leave_drafts_open(array $changes, string $message): void
    {
        $this->parser($changes);
        $this->send('Dua roti');
        $this->send('OK');
        $this->reply($message);
        $this->send('OK');
        $this->reply($message);
        $this->assertDatabaseCount('customers', 0);
        $this->assertDatabaseCount('pre_orders', 0);
        $this->assertDatabaseCount('sales', 0);
    }

    public static function invalidDrafts(): array
    {
        return [
            'excess deposit' => [['deposit' => 30001], 'Total cannot be lower than the deposit.'],
            'past pickup' => [['pickup_date' => '2000-01-01'], 'The pickup date field must be a date after or equal to today.'],
            'future sale' => [['type' => 'sale', 'payment' => 'cash', 'sale_date' => '2099-01-01 12:00'], 'The sale date field must be a date before or equal to now.'],
            'pay later without customer' => [['type' => 'sale', 'payment' => 'pay_later', 'customer_name' => null], 'The customer id field is required.'],
        ];
    }

    public function test_cancel_and_expiry_discard_drafts(): void
    {
        $this->parser();
        $this->send('Dua roti');
        $this->send('CANCEL');
        $this->reply('Draft discarded.');
        $this->send('OK');
        $this->reply('No draft to save.');
        $this->send('Dua roti');
        $this->travel(15)->minutes();
        $this->send('OK');
        $this->reply('No draft to save.');
        $this->assertDatabaseCount('pre_orders', 0);
    }

    public function test_unrecognized_messages_get_the_template(): void
    {
        $this->parser(failed: true);
        $this->send('Roti');
        $this->reply('Send an order in this format. Numbers come from /menu.

PO
Name: Bu Ani
Pickup: 06-12 10:00
2x 1 Low
Deposit: 50000 transfer
Note: optional

SALE
2x 3
Pay: cash, transfer, qris or later');
        $this->send('OK');
        $this->reply('No draft to save.');
    }

    public function test_menu_lists_numbers_and_keeps_the_draft(): void
    {
        $this->parser();
        $this->send('Dua roti');
        $this->send('/menu');
        $this->reply('Menu
1. Bread · Rp 15,000');
        $this->send('OK');
        $this->assertDatabaseCount('pre_orders', 1);
    }

    public function test_template_order_end_to_end(): void
    {
        $this->send('SALE
2x 1
Pay: cash');
        Http::assertSent(fn ($request) => str_contains($request['text'], 'Sale draft') && str_contains($request['text'], '2 × Bread'));
        $this->send('OK');
        $this->assertSame(30000, Sale::sole()->total);
    }

    public function test_template_errors_are_replied(): void
    {
        $this->send('SALE
2x 9');
        $this->reply('Line 2: menu number 9 not found. Send /menu.');
        $this->send('OK');
        $this->reply('No draft to save.');
    }

    public function test_customer_count_and_picker_use_exact_name(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = Customer::factory()->create(['name' => 'Sari']);
        PreOrder::place($customer->id, [['variant_id' => $this->product->id, 'option_ids' => [], 'qty' => 1]], today()->toDateString(), null, null);
        $this->get(route('customers'))->assertSee('1 open pre-order ·');
        Livewire::test('pages::cashier')->set('mode', 'pre-order')
            ->set('customerSearch', 'sari')->assertSee('Sari')->assertDontSee('+ Add "sari"', false)
            ->set('customerSearch', 'Sar')->assertSee('+ Add "Sar"', false);
    }
}
