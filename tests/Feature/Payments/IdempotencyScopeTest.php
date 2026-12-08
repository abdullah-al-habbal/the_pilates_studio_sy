<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\ClubExpense;
use App\Models\MerchandiseOrder;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * A reused Idempotency-Key may only replay the SAME request. Anything else is refused: replaying
 * another entity's or another admin's row would hand back (and hide) a payment that was never made.
 */
final class IdempotencyScopeTest extends PaymentTestCase
{
    private function item(): CenterMerchandise
    {
        $item = CenterMerchandise::factory()->create(['stock_quantity' => 10]);
        $item->prices()->create(['currency_id' => $this->usd->id, 'amount' => 100]);

        return $item;
    }

    #[Test]
    public function an_expense_key_cannot_replay_another_admins_expense(): void
    {
        $body = ['category_name' => 'Rent', 'payments' => [$this->line($this->usd, 10)]];
        $headers = ['Idempotency-Key' => 'exp-key'];

        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', $body, $headers)->assertCreated();
        $other = User::factory()->create(['role' => $this->admin->role]);

        $this->actingAs($other)->postJson('/admin/operations/finance/expenses', $body, $headers)->assertStatus(422);
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', $body, $headers)->assertCreated();

        $this->assertSame(1, ClubExpense::query()->count());
    }

    #[Test]
    public function a_package_key_cannot_replay_for_a_different_client(): void
    {
        $headers = ['Idempotency-Key' => 'pkg-key'];
        $this->actingAs($this->admin);

        $this->withHeaders($headers)->assign([$this->line($this->usd, 150)])->assertCreated();
        $stranger = User::factory()->create();
        $this->withHeaders($headers)->assign([$this->line($this->usd, 150)], for: $stranger)->assertStatus(422);

        $this->assertSame(1, Booking::query()->count());
    }

    #[Test]
    public function an_order_key_cannot_replay_for_a_different_item_and_a_walk_in_replay_makes_one_user(): void
    {
        $item = $this->item();
        $other = $this->item();
        $headers = ['Idempotency-Key' => 'ord-key'];
        $order = ['customer_id' => $this->client->id, 'merchandise_id' => $item->id, 'quantity' => 1, 'currency_id' => $this->usd->id];

        $this->actingAs($this->admin)->postJson('/admin/operations/store/orders', $order, $headers)->assertCreated();
        $this->actingAs($this->admin)->postJson('/admin/operations/store/orders', [...$order, 'merchandise_id' => $other->id], $headers)->assertStatus(422);

        $walkIn = ['fullname' => 'Walk In', 'phone_number' => '0999111222', 'merchandise_id' => $item->id, 'quantity' => 1, 'currency_id' => $this->usd->id];
        $users = User::query()->count();
        $first = $this->actingAs($this->admin)->postJson('/admin/operations/store/walk-in-order', $walkIn, ['Idempotency-Key' => 'walk-key'])->assertCreated();
        $second = $this->actingAs($this->admin)->postJson('/admin/operations/store/walk-in-order', $walkIn, ['Idempotency-Key' => 'walk-key'])->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame($users + 1, User::query()->count(), 'a replay must not create a second walk-in user');
        $this->assertSame(2, MerchandiseOrder::query()->count());
    }
}
