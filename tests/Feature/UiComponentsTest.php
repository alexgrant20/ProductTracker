<?php

namespace Tests\Feature;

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
}
