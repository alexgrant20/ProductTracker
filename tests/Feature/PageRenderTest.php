<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PreOrder;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageRenderTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_login_page(): void
    {
        $this->get('/login')->assertOk()->assertSee('GraciaBakeHouse');
    }

    public function test_every_authenticated_page_renders(): void
    {
        $this->login();
        $variant = ProductVariant::factory()->create();
        $customer = Customer::factory()->create();
        $order = PreOrder::factory()->for($customer)->create();
        $sale = Sale::checkout(
            [['variant_id' => $variant->id, 'option_ids' => [], 'qty' => 1]],
            now()->toDateTimeString(),
            'cash',
            null,
        );

        foreach ([
            route('sales.show', $sale) => 'sales',
            route('pre-orders.show', $order) => 'pre-orders',
            route('customers.show', $customer) => 'customers',
            route('options') => 'products',
        ] as $url => $section) {
            $response = $this->get($url)->assertOk()->assertDontSee('wire:current', false);
            $href = preg_quote(route($section, absolute: false), '~');

            $this->assertMatchesRegularExpression('~<a\b(?=[^>]*href="'.$href.'")(?=[^>]*aria-current="page")[^>]*>~', $response->getContent());
        }

        foreach ([
            route('dashboard'),
            route('cashier'),
            route('sales'),
            route('pre-orders'),
            route('customers'),
            route('products'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    private function login(): void
    {
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'admin@test.id', 'password' => 'test-password']));
    }

    public function test_rail_marks_current_page(): void
    {
        $this->login();

        $this->get(route('cashier'))->assertOk()->assertSeeInOrder(['aria-label="Cashier"', 'aria-current="page"'], false);
    }

    public function test_shell_is_hidden_in_print(): void
    {
        $this->login();

        $response = $this->get(route('dashboard'))->assertOk();
        $this->assertMatchesRegularExpression('/<aside\b[^>]*print:hidden/', $response->getContent());
        $this->assertMatchesRegularExpression('/<nav\b[^>]*print:hidden/', $response->getContent());
    }
}
