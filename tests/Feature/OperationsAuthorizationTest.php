<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\Package;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Deletion rules that protect money and history, asked of the server directly, not of the buttons. */
final class OperationsAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/operations/records';

    private function paidOrder(): MerchandiseOrder
    {
        $currency = Currency::factory()->create(['code' => config('currency.base_currency'), 'exchange_rate' => 1]);
        $item = CenterMerchandise::factory()->create(['stock_quantity' => 5]);
        $order = MerchandiseOrder::factory()->create(['merchandise_id' => $item->id, 'quantity' => 1, 'currency_id' => $currency->id, 'paid_amount' => 10]);
        $this->assertTrue($order->paymentEntries()->exists());

        return $order;
    }

    #[Test]
    public function only_the_main_admin_deletes_a_paid_order_even_in_bulk(): void
    {
        $order = $this->paidOrder();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(self::URL . "/store-orders/{$order->id}/delete")->assertStatus(422);
        $this->postJson(self::URL . '/store-orders/bulk/delete', ['ids' => [$order->id]]);
        $this->assertNotNull(MerchandiseOrder::find($order->id));

        $this->actingAs(User::factory()->mainAdmin()->create());
        $this->postJson(self::URL . "/store-orders/{$order->id}/delete")->assertOk();
        $this->assertNull(MerchandiseOrder::find($order->id));
    }

    #[Test]
    public function bookings_and_packages_with_bookings_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->mainAdmin()->create());
        $package = Package::factory()->create();
        $booking = Booking::factory()->create(['user_id' => User::factory(), 'package_id' => $package->id]);

        foreach (['delete', 'force_delete'] as $action) {
            $this->postJson(self::URL . "/bookings/{$booking->id}/{$action}")->assertStatus(422);
            $this->postJson(self::URL . "/bookings/bulk/{$action}", ['ids' => [$booking->id]]);
            $this->postJson(self::URL . "/packages/{$package->id}/{$action}")->assertStatus(422);
        }
        $this->postJson(self::URL . '/packages/bulk/delete', ['ids' => [$package->id]]);

        $this->assertNotNull(Booking::find($booking->id));
        $this->assertNotNull(Package::find($package->id));
    }

    #[Test]
    public function a_visitor_is_turned_away(): void
    {
        $this->getJson(self::URL . '/users')->assertUnauthorized();
        $this->postJson(self::URL . '/users/1/delete')->assertUnauthorized();
        $this->get('/admin/operations')->assertRedirect();
    }

    #[Test]
    public function every_changing_route_is_behind_the_csrf_check(): void
    {
        $routes = collect(app('router')->getRoutes())
            ->filter(fn ($route): bool => str_starts_with($route->uri(), 'admin/operations') && array_diff($route->methods(), ['GET', 'HEAD']) !== []);

        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $this->assertContains('web', $route->gatherMiddleware(), $route->uri());
            $this->assertNotContains(PreventRequestForgery::class, $route->excludedMiddleware(), $route->uri());
        }
    }
}
