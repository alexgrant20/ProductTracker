<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\View\ViewException;
use InvalidArgumentException;
use Tests\TestCase;

class UiComponentsTest extends TestCase
{
    public function test_icon_renders_named_svg(): void
    {
        $this->blade('<x-icon name="cashier" class="size-5" />')
            ->assertSee('<svg', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertSee('size-5');
    }

    public function test_icon_rejects_unknown_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown icon: nope');

        try {
            $this->blade('<x-icon name="nope" />');
        } catch (ViewException $exception) {
            while ($exception instanceof ViewException && $exception->getPrevious() !== null) {
                $exception = $exception->getPrevious();
            }

            throw $exception;
        }
    }

    public function test_stock_badge_tones(): void
    {
        $this->blade('<x-stock-badge :stock="0">Out</x-stock-badge>')->assertSee('bg-berry');
        $this->blade('<x-stock-badge :stock="50">50 left</x-stock-badge>')
            ->assertDontSee('bg-berry')
            ->assertDontSee('bg-wheat');
    }

    public function test_button_renders_link_when_href_given(): void
    {
        $this->blade('<x-button href="/cashier">Go</x-button>')
            ->assertSee('<a', false)->assertSee('href="/cashier"', false)->assertDontSee('<button', false);
    }

    public function test_button_forwards_livewire_attributes(): void
    {
        $this->blade('<x-button wire:click="save">Save</x-button>')
            ->assertSee('wire:click="save"', false)->assertSee('type="button"', false);
    }

    public function test_button_only_renders_disabled_for_disabled_buttons(): void
    {
        $this->blade('<x-button :disabled="true">Save</x-button>')->assertSee(' disabled="disabled"', false);
        $this->blade('<x-button :disabled="false">Save</x-button>')->assertDontSee(' disabled=', false);
        $this->blade('<x-button href="/cashier" :disabled="true">Go</x-button>')->assertDontSee(' disabled=', false);
    }

    public function test_active_chip_button_is_pressed(): void
    {
        $this->blade('<x-chip :active="true">7 days</x-chip>')->assertSee('aria-pressed="true"', false);
    }

    public function test_active_chip_link_is_current(): void
    {
        $this->blade('<x-chip href="/products" :active="true">Products</x-chip>')->assertSee('aria-current="page"', false);
    }

    public function test_input_shows_validation_error(): void
    {
        $this->withViewErrors(['note' => 'Too long']);

        $this->blade('<x-input name="note" label="Note" wire:model="note" />')
            ->assertSee('Too long')->assertSee('wire:model="note"', false);
    }

    public function test_page_header_shows_date_line(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01'));

        $this->blade('<x-page-header title="Cashier" />')->assertSee('Tuesday, 1 December')->assertSee('Cashier');
    }

    public function test_thumb_maps_category_keywords(): void
    {
        $this->blade('<x-product-thumb name="Milk Bread" category="Roti Manis" />')
            ->assertSee('<svg', false)->assertSee('bg-wheat');
        $this->blade('<x-product-thumb name="Coffee" category="Drinks" />')
            ->assertSee('<svg', false)->assertSee('bg-sprout');
    }

    public function test_thumb_falls_back_to_monogram(): void
    {
        $this->blade('<x-product-thumb name="apple pie" category="Seasonal" />')
            ->assertSee('>A<', false)->assertDontSee('<svg', false);
    }

    public function test_thumb_without_category_uses_sprout(): void
    {
        $this->blade('<x-product-thumb name="Apple Pie" />')->assertSee('bg-sprout');
    }
}
