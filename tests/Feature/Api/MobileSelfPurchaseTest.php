<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Enums\BookingStatusEnum;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\Booking;
use App\Models\ClassSession;
use App\Models\Package;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Services\BookingSession\BookingSessionService;
use App\Services\Finance\DailyBalanceService;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Payments\PaymentTestCase;

/**
 * A mobile purchase is a REQUEST: there is no payment gateway, so it waits in pending_payment, holds
 * no credits and no ledger lines, and is never revenue until staff record the money.
 */
final class MobileSelfPurchaseTest extends PaymentTestCase
{
    private function purchase(array $body = [], array $headers = [], ?User $as = null)
    {
        $this->withoutMiddleware(CheckAppVersionMiddleware::class); // the version gate is not under test
        Sanctum::actingAs($as ?? $this->client);

        return $this->postJson('/api/v1/bookings', ['package_id' => $this->package->id, ...$body], $headers);
    }

    private function pending(): Booking
    {
        return Booking::where('user_id', $this->client->id)->firstOrFail();
    }

    private function revenueToday(): int
    {
        $this->actingAs($this->mainAdmin);
        $summary = app(DailyBalanceService::class)->getSummary(now()->toDateString(), null, false)->keyBy('currencyCode');

        return (int) ($summary['USD']->totalRevenue ?? 0) + (int) ($summary['SYP']->totalRevenue ?? 0);
    }

    #[Test]
    public function a_purchase_request_is_pending_holds_no_credits_and_is_not_revenue(): void
    {
        $this->purchase()->assertCreated()->assertJsonPath('data.status', 'pending_payment');

        $b = $this->pending();
        $this->assertSame(BookingStatusEnum::PENDING_PAYMENT, $b->status);
        $this->assertSame(0, $b->remaining_credits);
        $this->assertSame($b->total_credits, $b->released_credits, 'credits are not sold until paid');
        $this->assertSame(0, $b->used_credits);
        $this->assertNull($b->paid_amount);
        $this->assertNull($b->expires_at);
        $this->assertSame('pending', $b->payment_origin);
        $this->assertSame(150, (int) $b->price_base_amount);
        $this->assertDatabaseCount('payment_entries', 0);
        $this->assertSame(0, $this->revenueToday());
        $this->assertFalse($b->isActive());
    }

    #[Test]
    public function a_pending_booking_cannot_reserve_classes(): void
    {
        $this->purchase()->assertCreated();
        $class = ClassSession::factory()->create(['date' => now()->addDays(2)->toDateString()]);

        $this->expectException(ValidationException::class);
        try {
            app(BookingSessionService::class)->reserve($this->pending()->id, $class->id);
        } finally {
            $this->assertDatabaseCount('booking_sessions', 0);
        }
    }

    #[Test]
    public function a_wrong_client_amount_is_rejected_and_a_right_one_is_not_stored(): void
    {
        config(['payments.split_enabled' => false]);

        $this->purchase(['paid_amount' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('bookings', 0);

        $this->purchase(['paid_amount' => 150])->assertCreated();
        $this->assertNull($this->pending()->paid_amount, 'a claimed amount is never stored as paid');
        $this->assertDatabaseCount('payment_entries', 0);
    }

    #[Test]
    public function client_supplied_price_status_credit_and_rate_fields_are_ignored(): void
    {
        $this->purchase([
            'price' => 1, 'amount' => 1, 'status' => 'active', 'exchange_rate' => 99999, 'payment_origin' => 'paid',
            'exchange_rate_snapshot' => 99999, 'total_credits' => 999, 'remaining_credits' => 999,
        ])->assertCreated();

        $b = $this->pending();
        $this->assertSame(BookingStatusEnum::PENDING_PAYMENT, $b->status);
        $this->assertSame(8, $b->total_credits);
        $this->assertSame(0, $b->remaining_credits);
        $this->assertSame(150, (int) $b->price_base_amount);
        $this->assertNotEquals(99999.0, (float) $b->exchange_rate_snapshot);
    }

    #[Test]
    public function the_same_request_twice_is_one_booking_and_another_package_is_refused_until_resolved(): void
    {
        $this->purchase()->assertCreated();
        $this->purchase()->assertCreated();
        $this->assertSame(1, Booking::where('user_id', $this->client->id)->count());

        $other = $this->packageWithBasePrice(90, 4);
        $this->purchase(['package_id' => $other->id])->assertUnprocessable();
        $this->assertSame(1, Booking::where('user_id', $this->client->id)->count());
    }

    #[Test]
    public function a_customer_with_an_active_package_cannot_request_another(): void
    {
        $this->assign([$this->line($this->usd, 150)])->assertCreated();

        $this->purchase()->assertUnprocessable();
        $this->assertSame(1, Booking::where('user_id', $this->client->id)->count());
    }

    #[Test]
    public function replaying_an_idempotency_key_returns_the_same_booking(): void
    {
        $first = $this->purchase([], ['Idempotency-Key' => 'abc-123'])->assertCreated()->json('data.id');
        $second = $this->purchase([], ['Idempotency-Key' => 'abc-123'])->assertCreated()->json('data.id');

        $this->assertSame($first, $second);
        $this->assertSame(1, Booking::count());
    }

    #[Test]
    public function reusing_a_key_for_a_different_package_is_refused_not_replayed(): void
    {
        $this->purchase([], ['Idempotency-Key' => 'pkg-key'])->assertCreated();
        $other = Package::factory()->create(['total_credits' => 4]);

        $this->purchase(['package_id' => $other->id], ['Idempotency-Key' => 'pkg-key'])->assertStatus(422);

        $this->assertSame(1, Booking::count());
        $this->assertSame($this->package->id, $this->pending()->package_id);
    }

    #[Test]
    public function another_users_idempotency_key_never_returns_their_booking(): void
    {
        $this->purchase([], ['Idempotency-Key' => 'shared-key'])->assertCreated();
        $mine = $this->pending();

        $response = $this->purchase([], ['Idempotency-Key' => 'shared-key'], User::factory()->create());

        $response->assertCreated();
        $this->assertNotSame($mine->id, $response->json('data.id'));
        $this->assertSame(2, Booking::count());
    }

    #[Test]
    public function a_free_package_activates_at_once_with_no_ledger_lines(): void
    {
        $free = $this->packageWithBasePrice(0, 4);

        $this->purchase(['package_id' => $free->id])->assertCreated()->assertJsonPath('data.status', 'active');

        $b = $this->pending();
        $this->assertSame('free', $b->payment_origin);
        $this->assertSame(4, $b->remaining_credits);
        $this->assertDatabaseCount('payment_entries', 0);
    }

    #[Test]
    public function staff_recording_the_money_confirms_the_same_booking(): void
    {
        $this->purchase(['currency_id' => $this->syp->id])->assertCreated();
        $pending = $this->pending();

        $this->assign([$this->line($this->usd, 50), $this->line($this->syp, 1500000)])->assertCreated();

        $b = $pending->refresh();
        $this->assertSame(1, Booking::where('user_id', $this->client->id)->count(), 'the request is confirmed, not duplicated');
        $this->assertSame(BookingStatusEnum::ACTIVE, $b->status);
        $this->assertSame(8, $b->remaining_credits);
        $this->assertSame(0, $b->released_credits);
        $this->assertSame('paid', $b->payment_origin);
        $this->assertSame($this->admin->id, $b->payment_confirmed_by);
        $this->assertNotNull($b->payment_confirmed_at);
        $this->assertSame(2, PaymentEntry::where('payable_id', $b->id)->where('direction', 'in')->count());
        $this->assertGreaterThan(0, $this->revenueToday());
    }

    #[Test]
    public function confirmation_is_not_repeatable_and_never_duplicates_ledger_lines(): void
    {
        $this->purchase()->assertCreated();
        $this->assign([$this->line($this->usd, 150)])->assertCreated();
        $lines = PaymentEntry::count();

        $this->assign([$this->line($this->usd, 150)])->assertUnprocessable();

        $this->assertSame($lines, PaymentEntry::count());
        $this->assertSame(1, Booking::where('user_id', $this->client->id)->count());
    }

    #[Test]
    public function a_wrong_total_leaves_the_request_pending(): void
    {
        $this->purchase()->assertCreated();

        $this->assign([$this->line($this->usd, 10)])->assertUnprocessable();

        $this->assertSame(BookingStatusEnum::PENDING_PAYMENT, $this->pending()->status);
        $this->assertDatabaseCount('payment_entries', 0);
    }

    #[Test]
    public function the_legacy_single_currency_flow_confirms_too(): void
    {
        config(['payments.split_enabled' => false]);
        $this->purchase()->assertCreated();

        $this->actingAs($this->admin)->postJson($this->assignUri(), ['user_id' => $this->client->id, 'currency_id' => $this->usd->id])->assertCreated();

        $b = $this->pending();
        $this->assertSame(BookingStatusEnum::ACTIVE, $b->status);
        $this->assertSame(150, (int) $b->paid_amount);
        $this->assertSame(1, PaymentEntry::where('payable_id', $b->id)->count());
    }

    #[Test]
    public function assigning_another_package_supersedes_the_request_without_touching_money(): void
    {
        $this->purchase()->assertCreated();
        $request = $this->pending();
        $other = $this->packageWithBasePrice(90, 4);

        $this->assign([$this->line($this->usd, 90)], package: $other)->assertCreated();

        $this->assertSame(BookingStatusEnum::CANCELLED, $request->refresh()->status);
        $this->assertSame(0, PaymentEntry::where('payable_id', $request->id)->count());
        $this->assertSame(1, Booking::where('user_id', $this->client->id)->where('status', 'active')->count());
    }

    #[Test]
    public function staff_can_cancel_a_pending_request_but_customers_cannot(): void
    {
        $this->purchase()->assertCreated();
        $b = $this->pending();
        $uri = "/admin/operations/bookings/{$b->id}/cancel-pending";

        $this->actingAs($this->client)->postJson($uri)->assertForbidden();
        $this->assertSame(BookingStatusEnum::PENDING_PAYMENT, $b->refresh()->status);

        $this->actingAs($this->admin)->postJson($uri)->assertOk();
        $this->assertSame(BookingStatusEnum::CANCELLED, $b->refresh()->status);

        $this->actingAs($this->admin)->postJson($uri)->assertUnprocessable();
    }

    #[Test]
    public function unconfirmed_requests_expire_and_active_ones_never_do(): void
    {
        $this->purchase()->assertCreated();
        $old = $this->pending();
        $old->forceFill(['purchased_at' => now()->subHours(73)])->save();

        $paidUser = User::factory()->create();
        $this->assign([$this->line($this->usd, 150)], for: $paidUser)->assertCreated();
        Booking::where('user_id', $paidUser->id)->update(['purchased_at' => now()->subDays(30)]);

        $this->artisan('bookings:cancel-stale-pending')->assertSuccessful();

        $this->assertSame(BookingStatusEnum::CANCELLED, $old->refresh()->status);
        $this->assertSame(BookingStatusEnum::ACTIVE, Booking::where('user_id', $paidUser->id)->first()->status);
    }

    #[Test]
    public function the_ledger_verifier_accepts_pending_requests_and_flags_money_on_one(): void
    {
        $this->purchase()->assertCreated();
        $this->artisan('finance:verify-payments')->assertSuccessful();

        PaymentEntry::query()->create([
            'direction' => 'in', 'payable_type' => PaymentEntry::TYPE_BOOKING, 'payable_id' => $this->pending()->id,
            'currency_id' => $this->usd->id, 'currency_code' => 'USD', 'decimal_places' => 2, 'amount' => 100,
            'rate_applied' => 1, 'rate_source' => 'system', 'occurred_at' => now(),
        ]);

        $this->artisan('finance:verify-payments')->assertFailed();
    }

    #[Test]
    public function staff_see_the_pending_request_in_client_details_and_it_is_not_an_active_package(): void
    {
        $this->purchase()->assertCreated();

        $this->actingAs($this->admin)->getJson("/admin/operations/clients/{$this->client->id}/details")
            ->assertOk()
            ->assertJsonPath('data.pending_package.package_id', $this->package->id)
            ->assertJsonPath('data.pending_package.price_base_amount', 150)
            ->assertJsonPath('data.active_package', null);
    }

    #[Test]
    public function validity_starts_when_the_money_is_recorded_not_when_it_was_requested(): void
    {
        $this->package->update(['validity_days' => 30]);
        $this->purchase()->assertCreated();
        $this->pending()->forceFill(['purchased_at' => now()->subDays(10)])->save();

        $this->assign([$this->line($this->usd, 150)])->assertCreated();

        $b = $this->pending();
        $this->assertTrue($b->expires_at->greaterThan(now()->addDays(29)), 'the 30 days start at confirmation');
        $this->assertTrue($b->purchased_at->greaterThan(now()->subMinute()));
    }
}
