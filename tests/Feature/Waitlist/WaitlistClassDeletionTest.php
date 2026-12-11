<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Models\BookingSession;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\WaitlistEntry;
use App\Models\WaitlistVacancy;
use App\Services\BookingSession\BookingSessionService;
use App\Services\Classes\ClassLifecycleService;
use App\Services\Classes\ClassSessionGenerationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Hard-deleting a class's sessions is allowed once no booking_sessions remain. Waitlist history
 * (entries and vacancies, live or closed) must go with the session instead of blocking the delete.
 */
final class WaitlistClassDeletionTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    #[Test]
    public function a_class_force_delete_removes_waitlist_rows_of_sessions_without_bookings(): void
    {
        $session = $this->sessionWithWaitlistButNoBookings();

        app(ClassLifecycleService::class)->forceDelete((int) $session->class_id);

        $this->assertNull(Classes::withTrashed()->find($session->class_id));
        $this->assertNull(ClassSession::withTrashed()->find($session->id));
        $this->assertSame(0, WaitlistEntry::query()->count());
        $this->assertSame(0, WaitlistVacancy::query()->count());
    }

    #[Test]
    public function regenerating_a_schedule_removes_waitlist_rows_of_the_old_sessions(): void
    {
        $session = $this->sessionWithWaitlistButNoBookings();
        $class = Classes::query()->findOrFail($session->class_id);

        app(ClassSessionGenerationService::class)->regenerate($class);

        $this->assertNull(ClassSession::withTrashed()->find($session->id));
        $this->assertSame(0, WaitlistEntry::query()->where('class_session_id', $session->id)->count());
        $this->assertSame(0, WaitlistVacancy::query()->where('class_session_id', $session->id)->count());
    }

    /**
     * A full session with a waiting client and a recorded vacancy, whose only reservation was then
     * deleted outright (deleteReservation removes the booking_sessions row).
     */
    private function sessionWithWaitlistButNoBookings(): ClassSession
    {
        $session = $this->fullSession(1);
        $this->waiting($session);
        $this->waiting($session, attributes: ['status' => 'left', 'resolved_at' => now()]);

        WaitlistVacancy::factory()->create([
            'class_session_id' => $session->id,
            'source' => WaitlistVacancySourceEnum::CANCELLATION->value,
            'mode' => WaitlistVacancyModeEnum::AUTO->value,
            'status' => WaitlistVacancyStatusEnum::UNFILLED->value,
        ]);

        app(BookingSessionService::class)->deleteReservation(
            BookingSession::query()->where('class_session_id', $session->id)->sole(),
        );

        $this->assertSame(0, BookingSession::query()->where('class_session_id', $session->id)->count());
        $this->assertGreaterThan(0, WaitlistEntry::query()->where('class_session_id', $session->id)->count());

        return $session;
    }
}
