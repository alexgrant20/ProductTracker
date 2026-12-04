<?php

namespace Tests\Feature;

use App\Models\Option;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\OrderParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrderParserTest extends TestCase
{
    use RefreshDatabase;

    private ProductVariant $coffeeLarge;

    private ProductVariant $toast;

    private Option $low;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-04 09:00', 'Asia/Jakarta'));

        $coffee = Product::create(['name' => 'Milk Coffee']);
        $this->coffeeLarge = $coffee->variants()->create(['name' => '1 L', 'price' => 30000, 'cost_price' => 10000, 'stock' => 10]);
        $coffee->variants()->create(['name' => '250 ml', 'price' => 12000, 'cost_price' => 4000, 'stock' => 10]);
        $sugar = OptionGroup::create(['name' => 'Sugar level']);
        $sugar->options()->create(['name' => 'No']);
        $this->low = $sugar->options()->create(['name' => 'Low']);
        $sugar->options()->create(['name' => 'Normal', 'is_default' => true]);
        $coffee->optionGroups()->attach($sugar);
        $this->toast = Product::create(['name' => 'Toast'])->variants()->create(['price' => 15000, 'cost_price' => 5000, 'stock' => 10]);
    }

    private function parse(string $text): ?array
    {
        return app(OrderParser::class)->parse($text);
    }

    public function test_menu_numbers_variants_in_catalog_order(): void
    {
        $this->assertSame(
            "Menu\n1. Milk Coffee 1 L · Rp 30,000\n2. Milk Coffee 250 ml · Rp 12,000\n3. Toast · Rp 15,000\n\nOptions\nSugar level: No / Low / Normal (default)",
            app(OrderParser::class)->menu(),
        );

        Product::query()->delete();
        $this->assertSame('No products yet.', app(OrderParser::class)->menu());
    }

    public function test_parses_a_pre_order(): void
    {
        $this->assertSame([
            'type' => 'pre_order',
            'customer_name' => 'Bu Ani',
            'items' => [
                ['variant_id' => $this->coffeeLarge->id, 'option_ids' => [$this->low->id], 'qty' => 2],
                ['variant_id' => $this->toast->id, 'option_ids' => [], 'qty' => 1],
            ],
            'pickup_date' => '2026-12-06',
            'pickup_time' => '10:00',
            'sale_date' => null,
            'deposit' => 50000,
            'deposit_method' => 'transfer',
            'payment' => null,
            'note' => 'no ice',
        ], $this->parse("PO\nName: Bu Ani\nPickup: 06-12 10:00\n2x 1 Low\n1x 3\nDeposit: 50000 transfer\nNote: no ice"));
    }

    public function test_parses_sales_with_and_without_payment(): void
    {
        $this->assertSame([
            'type' => 'sale',
            'customer_name' => null,
            'items' => [['variant_id' => $this->coffeeLarge->id + 1, 'option_ids' => [], 'qty' => 2]],
            'pickup_date' => null,
            'pickup_time' => null,
            'sale_date' => null,
            'deposit' => 0,
            'deposit_method' => null,
            'payment' => 'qris',
            'note' => null,
        ], $this->parse("SALE\n2x 2\nPay: qris"));

        $this->assertSame('pay_later', $this->parse("SALE\nName: Sari\n1x 3")['payment']);
        $this->assertSame('pay_later', $this->parse("SALE\nName: Sari\n1x 3\nPay: later")['payment']);
        $this->assertSame('Sari', $this->parse("SALE\nName: Sari\n1x 3\nPay: later")['customer_name']);
    }

    public function test_pickup_accepts_a_year_and_no_time(): void
    {
        $draft = $this->parse("PO\nName: Bu Ani\nPickup: 05-01-2027\n1x 3");

        $this->assertSame('2027-01-05', $draft['pickup_date']);
        $this->assertNull($draft['pickup_time']);
    }

    public function test_ignores_blank_lines_spacing_and_case(): void
    {
        $draft = $this->parse("\r\n  po \r\n\r\nname:  Bu Ani \r\npickup: 06-12\r\n 2 X 1  low \r\n");

        $this->assertSame('pre_order', $draft['type']);
        $this->assertSame('Bu Ani', $draft['customer_name']);
        $this->assertSame('2026-12-06', $draft['pickup_date']);
        $this->assertSame([['variant_id' => $this->coffeeLarge->id, 'option_ids' => [$this->low->id], 'qty' => 2]], $draft['items']);
        $this->assertSame(0, $draft['deposit']);
    }

    public function test_option_names_can_have_several_words_and_must_be_unambiguous(): void
    {
        $ice = OptionGroup::create(['name' => 'Ice']);
        $ice->options()->create(['name' => 'No']);
        $ice->options()->create(['name' => 'Normal', 'is_default' => true]);
        $extra = $ice->options()->create(['name' => 'Extra ice']);
        $this->coffeeLarge->product->optionGroups()->attach($ice);

        $this->assertSame([$this->low->id, $extra->id], $this->parse("SALE\n2x 1 Low extra  ICE\nPay: cash")['items'][0]['option_ids']);

        try {
            $this->parse("SALE\n2x 1 No\nPay: cash");
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $this->assertSame('Line 2: option "No" is in several groups.', collect($exception->errors())->flatten()->first());
        }
    }

    public function test_returns_null_for_other_messages(): void
    {
        $this->assertNull($this->parse('halo'));
        $this->assertNull($this->parse(''));
    }

    #[DataProvider('invalidTemplates')]
    public function test_errors_name_the_line(string $text, string $message): void
    {
        try {
            $this->parse($text);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $this->assertSame($message, collect($exception->errors())->flatten()->first());
        }
    }

    public static function invalidTemplates(): array
    {
        return [
            'unknown number' => ["SALE\n2x 9", 'Line 2: menu number 9 not found. Send /menu.'],
            'unknown option' => ["SALE\n2x 1 Lwo", 'Line 2: option "Lwo" not found for Milk Coffee 1 L.'],
            'two options one group' => ["SALE\n2x 1 Low Normal", 'Choose one option per group.'],
            'bad date' => ["PO\nName: A\nPickup: 6 Dec\n1x 3", 'Line 3: use DD-MM or DD-MM-YYYY, optionally followed by HH:MM.'],
            'impossible date' => ["PO\nName: A\nPickup: 31-02\n1x 3", 'Line 3: use DD-MM or DD-MM-YYYY, optionally followed by HH:MM.'],
            'past date' => ["PO\nName: A\nPickup: 03-12\n1x 3", 'Line 3: pickup date is in the past.'],
            'bad deposit' => ["PO\nName: A\nPickup: 06-12\n1x 3\nDeposit: 50rb", 'Line 5: deposit must be an amount, optionally followed by cash, transfer or qris.'],
            'deposit without method' => ["PO\nName: A\nPickup: 06-12\n1x 3\nDeposit: 5000", 'Line 5: add cash, transfer or qris after the deposit amount.'],
            'bad payment' => ["SALE\n1x 3\nPay: card", 'Line 3: payment must be cash, transfer, qris or later.'],
            'deposit on sale' => ["SALE\n1x 3\nDeposit: 1000", 'Line 3: Deposit is only for PO.'],
            'pay on pre-order' => ["PO\nName: A\nPickup: 06-12\n1x 3\nPay: cash", 'Line 5: Pay is only for SALE.'],
            'pickup on sale' => ["SALE\n1x 3\nPickup: 06-12", 'Line 3: Pickup is only for PO.'],
            'unknown line' => ["SALE\n1x 3\nhello", 'Line 3: not understood. Send /menu for numbers.'],
            'po without name' => ["PO\nPickup: 06-12\n1x 3", 'Name is required for PO.'],
            'po without pickup' => ["PO\nName: A\n1x 3", 'Pickup is required for PO.'],
            'pay later without name' => ["SALE\n1x 3", 'Name is required when paying later.'],
            'no items' => ["SALE\nPay: cash", 'Add at least one item.'],
        ];
    }
}
