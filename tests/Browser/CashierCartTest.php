<?php

namespace Tests\Browser;

use App\Models\ProductVariant;
use App\Models\User;
use Facebook\WebDriver\Chrome\ChromeDevToolsDriver;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class CashierCartTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function test_failed_checkout_reopens_the_closed_mobile_cart(): void
    {
        $user = User::factory()->create();
        $product = ProductVariant::factory()->create()->product;

        $this->browse(function (Browser $browser) use ($user, $product): void {
            $this->setViewport($browser, 390, 844);

            $browser->loginAs($user)
                ->visitRoute('cashier')
                ->assertMissing('#cart')
                ->press($product->name)
                ->waitFor('[aria-controls="cart"]')
                ->click('[aria-controls="cart"]')
                ->waitFor('#cart')
                ->assertSeeIn('#cart', $product->name)
                ->press('Pay later')
                ->waitForTextIn('#cart', 'Customer (required)')
                ->click('[aria-label="Close cart"]')
                ->waitUntilMissing('#cart');

            // Submit through the normal form handler while the sheet is hidden.
            $browser->script("document.querySelector('#cart').requestSubmit()");

            $browser->waitFor('#cart')
                ->waitForTextIn('#cart', 'The customer id field is required.')
                ->assertVisible('#cart');
        });
    }

    public function test_desktop_cart_is_visible_on_page_load(): void
    {
        $user = User::factory()->create();

        $this->browse(function (Browser $browser) use ($user): void {
            $this->setViewport($browser, 1280, 900);

            $browser->loginAs($user)
                ->visitRoute('cashier')
                ->waitFor('#cart')
                ->assertSeeIn('#cart', 'Current order');
        });
    }

    private function setViewport(Browser $browser, int $width, int $height): void
    {
        (new ChromeDevToolsDriver($browser->driver))->execute('Emulation.setDeviceMetricsOverride', [
            'width' => $width,
            'height' => $height,
            'deviceScaleFactor' => 1,
            'mobile' => false,
        ]);
    }
}
