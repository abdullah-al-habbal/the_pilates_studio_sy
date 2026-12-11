<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Services\Booking\BookingFreezeService;
use App\Services\Finance\DailyBalanceService;
use App\Support\Finance\PaymentEntryPresenter;
use App\Support\Time\StudioTime;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

/**
 * Freezing pauses validity, and the money of a freeze chain is counted exactly once.
 */
final class FreezeValidityAndPaymentsTest extends PaymentTestCase
{
    private function paidBooking(int $validityDays = 30): Booking
    {
        $this->package->update(['validity_days' => $validityDays, 'total_credits' => 8]);
        $this->assign([$this->line($this->usd, 150)])->assertCreated();

        return Booking::where('user_id', $this->client->id)->firstOrFail();
    }

    private function revenue(): int
    {
        $this->actingAs($this->mainAdmin);

        return (int) app(DailyBalanceService::class)->getSummary(StudioTime::now()->toDateString(), null, false)->keyBy('currencyCode')['USD']->totalRevenue;
    }

    private function studioDay(Carbon $c): string
    {
        return $c->copy()->setTimezone(StudioTime::timezone())->toDateString();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function the_frozen_time_is_not_deducted_from_validity(): void
    {
        $booking = $this->paidBooking(30);
        $freeze = app(BookingFreezeService::class);

        Carbon::setTestNow(now()->addDays(10));
        $freeze->freeze($booking->refresh());

        Carbon::setTestNow(now()->addDays(15)); // 15 days frozen
        $resumed = $freeze->unfreeze($booking->refresh());

        // 20 days were left when it was frozen, so 20 days from the day it resumes (day 25 -> day 45).
        $this->assertSame($this->studioDay(now()->addDays(20)), $this->studioDay($resumed->expires_at));
        $this->assertTrue($resumed->expires_at->isEndOfDay() || $resumed->expires_at->setTimezone(StudioTime::timezone())->isEndOfDay());
    }

    #[Test]
    public function repeated_cycles_never_drift_and_keep_credits_sessions_and_snapshots(): void
    {
        $booking = $this->paidBooking(30);
        $class = ClassSession::factory()->create(['date' => now()->addDays(40)->toDateString()]);
        BookingSession::factory()->create(['booking_id' => $booking->id, 'class_session_id' => $class->id]);
        $booking->update(['remaining_credits' => 7]);
        $freeze = app(BookingFreezeService::class);

        $current = $booking->refresh();
        $expected = $this->studioDay($current->expires_at);

        for ($cycle = 1; $cycle <= 3; $cycle++) {
            Carbon::setTestNow(now()->addDays(2));
            $freeze->freeze($current);
            Carbon::setTestNow(now()->addDays(5));
            $current = $freeze->unfreeze($current->refresh());
            $expected = $this->studioDay(Carbon::parse($expected)->addDays(5)->setTimezone('UTC'));

            $this->assertSame(7, $current->remaining_credits);
            $this->assertSame(8, $current->total_credits);
            $this->assertSame(1, BookingSession::where('booking_id', $current->id)->where('status', 'reserved')->count());
            $this->assertSame(150, (int) $current->paid_amount);
            $this->assertSame($this->usd->id, $current->currency_id);
            $this->assertSame(150, (int) $current->price_base_amount);
            $this->assertSame('paid', $current->payment_origin);
        }

        // three days of normal use plus three 5-day freezes: validity moved out by 15 days
        $this->assertSame($expected, $this->studioDay($current->expires_at));
        $this->assertSame(BookingStatusEnum::ACTIVE, $current->status);
        $this->assertSame(4, Booking::where('user_id', $this->client->id)->count());
    }

    #[Test]
    public function a_freeze_cycle_creates_no_financial_rows_and_does_not_change_revenue(): void
    {
        $booking = $this->paidBooking();
        $entries = PaymentEntry::count();
        $revenue = $this->revenue();
        $freeze = app(BookingFreezeService::class);

        $current = $booking;
        for ($i = 0; $i < 2; $i++) {
            $freeze->freeze($current->refresh());
            $current = $freeze->unfreeze($current->refresh());
        }

        $this->assertSame($entries, PaymentEntry::count());
        $this->assertSame($revenue, $this->revenue());
        $this->assertSame(0, PaymentEntry::where('payable_id', $current->id)->count(), 'ledger stays on the root booking');
        $this->assertCount(1, PaymentEntryPresenter::incomingFor($current, PaymentEntry::TYPE_BOOKING), 'the chain shows the one payment');
        $this->artisan('finance:verify-payments')->assertSuccessful();
    }

    #[Test]
    public function the_resumed_package_can_be_refunded_once_and_never_beyond_what_was_paid(): void
    {
        $booking = $this->paidBooking();
        $freeze = app(BookingFreezeService::class);
        $freeze->freeze($booking->refresh());
        $resumed = $freeze->unfreeze($booking->refresh());

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/bookings/{$resumed->id}/refund", [
            'target' => ['kind' => 'whole_base', 'amount' => 100],
            'lines' => [$this->line($this->usd, 100)],
            'close_booking' => false,
        ])->assertOk();

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/bookings/{$resumed->id}/refund", [
            'target' => ['kind' => 'whole_base', 'amount' => 51],
            'lines' => [$this->line($this->usd, 51)],
            'close_booking' => false,
        ])->assertStatus(422)->assertJsonPath('code', 'REFUND_EXCEEDS_REMAINING');

        $this->assertSame(1, Refund::count());
        $this->artisan('finance:verify-payments')->assertSuccessful();
    }

    #[Test]
    public function an_expired_package_cannot_be_frozen_and_one_frozen_after_expiry_cannot_resume(): void
    {
        $booking = $this->paidBooking(5);
        $freeze = app(BookingFreezeService::class);

        Carbon::setTestNow(now()->addDays(8));
        try {
            $freeze->freeze($booking->refresh());
            $this->fail('freezing an expired package must be refused');
        } catch (ValidationException) {
            $this->assertSame(BookingStatusEnum::ACTIVE, $booking->refresh()->status);
        }

        // legacy row frozen after its validity ended: nothing left to resume
        $booking->update(['status' => BookingStatusEnum::FROZEN->value, 'frozen_at' => now()]);
        $this->expectException(ValidationException::class);
        $freeze->unfreeze($booking->refresh());
    }
}
