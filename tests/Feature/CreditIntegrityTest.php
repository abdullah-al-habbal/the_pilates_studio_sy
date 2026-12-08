<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\Package;
use App\Models\User;
use App\Services\Booking\BookingFreezeService;
use App\Services\Booking\BookingService;
use App\Services\BookingSession\BookingSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Credit accounting: remaining + released + reserved rows = total for a live booking.
 */
final class CreditIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private function booking(int $total = 8, int $remaining = 8, BookingStatusEnum $status = BookingStatusEnum::ACTIVE, int $released = 0): Booking
    {
        $package = Package::factory()->create(['total_credits' => $total]);

        return Booking::factory()->create([
            'user_id' => User::factory()->create()->id,
            'package_id' => $package->id,
            'total_credits' => $total,
            'remaining_credits' => $remaining,
            'released_credits' => $released,
            'status' => $status->value,
            'expires_at' => now()->addMonth(),
        ]);
    }

    private function reserve(Booking $booking): BookingSession
    {
        return BookingSession::factory()->create([
            'booking_id' => $booking->id,
            'class_session_id' => ClassSession::factory()->create()->id,
        ]);
    }

    #[Test]
    public function deleting_a_reservation_gives_its_credit_back(): void
    {
        $booking = $this->booking(total: 8, remaining: 7);
        $session = $this->reserve($booking);

        app(BookingSessionService::class)->deleteReservation($session);

        $this->assertSame(8, $booking->refresh()->remaining_credits);
        $this->assertDatabaseMissing('booking_sessions', ['id' => $session->id]);
    }

    #[Test]
    public function deleting_a_cancelled_reservation_does_not_double_restore(): void
    {
        $booking = $this->booking(total: 8, remaining: 8);
        $session = BookingSession::factory()->cancelled()->create([
            'booking_id' => $booking->id,
            'class_session_id' => ClassSession::factory()->create()->id,
        ]);

        app(BookingSessionService::class)->deleteReservation($session);

        $this->assertSame(8, $booking->refresh()->remaining_credits);
    }

    #[Test]
    public function a_closed_booking_never_gets_credit_back_from_a_late_cancellation_or_deletion(): void
    {
        // Refund closed this booking: 5 unused credits released, 1 reserved session still holds a spent credit.
        $booking = $this->booking(total: 6, remaining: 0, status: BookingStatusEnum::CANCELLED, released: 5);
        $session = $this->reserve($booking);

        app(BookingService::class)->restoreCreditAfterCancellation($booking);
        $this->assertSame(0, $booking->refresh()->remaining_credits, 'refunded credit must not come back');

        app(BookingSessionService::class)->deleteReservation($session);
        $this->assertSame(0, $booking->refresh()->remaining_credits);
        $this->assertSame(BookingStatusEnum::CANCELLED, $booking->status);
    }

    #[Test]
    public function freeze_resume_carries_credits_without_double_counting(): void
    {
        $booking = $this->booking(total: 8, remaining: 5, status: BookingStatusEnum::ACTIVE);
        $service = app(BookingFreezeService::class);

        $service->freeze($booking);
        $resumed = $service->unfreeze($booking->refresh());

        $old = $booking->refresh();
        $this->assertSame(BookingStatusEnum::CANCELLED, $old->status);
        $this->assertSame(5, $old->released_credits);
        $this->assertSame(3, $old->used_credits, 'the 3 sessions actually used stay on the old booking');
        $this->assertSame(0, $resumed->used_credits);
        $this->assertSame(8, app(BookingService::class)->sumTotalCredits(), 'credits sold = 3 used + 5 carried, not 13');
    }

    #[Test]
    public function the_reconcile_command_reports_drift_and_changes_nothing(): void
    {
        $booking = $this->booking(total: 4, remaining: 4); // no reservation row, so consistent
        $drifted = $this->booking(total: 4, remaining: 3); // a credit is missing: no session explains it
        $this->reserve($booking);

        $this->artisan('bookings:reconcile-credits')->assertFailed();

        $this->assertSame(3, $drifted->refresh()->remaining_credits, 'report only: nothing is rewritten');
        $this->assertSame(4, $booking->refresh()->remaining_credits);
    }

    #[Test]
    public function the_reconcile_command_is_clean_when_credits_match_reservations(): void
    {
        $booking = $this->booking(total: 4, remaining: 3);
        $this->reserve($booking);

        $this->artisan('bookings:reconcile-credits', ['--booking' => $booking->id])->assertSuccessful();
    }
}
