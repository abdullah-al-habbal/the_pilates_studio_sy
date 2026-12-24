<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClassSessionStatusEnum;
use App\Models\ClassSession;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\Refund;
use App\Models\User;
use App\Records\Screens\StoreOrdersScreen;
use App\Records\Screens\UsersScreen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OperationsReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function upcoming_sessions_take_a_new_capacity_with_a_reason(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $session = ClassSession::factory()->create(['date' => now()->addWeek()->toDateString(), 'status' => ClassSessionStatusEnum::SCHEDULED->value]);
        $url = "/admin/operations/classes/{$session->class_id}/capacity";

        $this->postJson($url, ['capacity' => 3])->assertJsonValidationErrors('reason');
        $this->postJson($url, ['capacity' => 3, 'reason' => 'Smaller room'])->assertOk();

        $this->assertSame(3, $session->refresh()->total_spots);
        $this->assertSame(3, $session->class->total_spots);
    }

    #[Test]
    public function a_reused_phone_number_stops_a_restore_with_a_reason(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $old = User::factory()->create(['phone_number' => '0990000009']);
        $old->delete();
        User::factory()->create(['phone_number' => '0990000009']);

        $this->postJson("/admin/operations/records/users/{$old->id}/restore")->assertStatus(422)
            ->assertJsonPath('message', (new UsersScreen)->text('restore_taken'));
    }

    #[Test]
    public function a_refunded_order_is_never_deletable(): void
    {
        Currency::factory()->create(['code' => config('currency.base_currency'), 'is_active' => true]);
        $main = User::factory()->mainAdmin()->create();
        $this->actingAs($main);
        $order = MerchandiseOrder::factory()->create();

        Refund::factory()->create(['refundable_type' => $order::class, 'refundable_id' => $order->id]);

        $this->assertSame((new StoreOrdersScreen)->text('delete_blocked'), (new StoreOrdersScreen)->canDelete($order));
        $this->postJson("/admin/operations/records/store-orders/{$order->id}/delete")->assertStatus(422);
        $this->assertModelExists($order);
    }
}
