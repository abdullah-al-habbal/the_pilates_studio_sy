<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyFilledViaEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\WaitlistVacancy;
use App\Services\BookingSession\BookingSessionService;
use App\Support\Time\StudioTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A seat taken outside the waitlist (client booking, staff reservation, walk-in) closes the
 * booker's own entry and fills the oldest open vacancy, so no vacancy outlives its seat.
 */
final class WaitlistDirectBookingTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private BookingSessionService $bookingSessions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingSessions = app(BookingSessionService::class);
    }

    /**
     * One-spot session, one waiter, the holder cancels: one open vacancy.
     *
     * @return array{0: ClassSession, 1: User}
     */
    private function sessionWithOpenVacancy(?CarbonImmutable $startsAt = null): array
    {
        $session = $this->classSessionAt(1, $startsAt);
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $waiter = $this->client();
        $this->waiting($session, $waiter);

        // Inside the cancellation window only staff may cancel (override).
        $startsAt === null
            ? $this->bookingSessions->cancel($reservation->id, $holder)
            : $this->bookingSessions->cancel($reservation->id, User::factory()->admin()->create(), adminOverride: true);
        $this->assertSame(1, WaitlistVacancy::query()->where('status', WaitlistVacancyStatusEnum::OPEN->value)->count());

        return [$session, $waiter];
    }

    #[Test]
    public function a_waiter_who_books_the_seat_directly_leaves_the_list_as_booked_directly(): void
    {
        [$session, $waiter] = $this->sessionWithOpenVacancy();
        $booking = $waiter->activeCreditBooking()->firstOrFail();

        $row = $this->bookingSessions->reserve($booking->id, $session->id);

        $entry = $waiter->waitlistEntries()->sole();
        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_DIRECTLY, $entry->status);
        $this->assertSame($row->id, $entry->booking_session_id);
        $this->assertSame($booking->id, $entry->booking_id);
        $this->assertNotNull($entry->resolved_at);

        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyStatusEnum::FILLED, $vacancy->status);
        $this->assertSame(WaitlistVacancyFilledViaEnum::PUBLIC_BOOKING, $vacancy->filled_via);
        $this->assertSame($entry->id, $vacancy->filled_entry_id);
        $this->assertSame($row->id, $vacancy->filled_booking_session_id);
        $this->assertNotNull($vacancy->closed_at);
    }

    #[Test]
    public function an_outsider_who_takes_the_seat_fills_the_vacancy_and_the_waiter_keeps_waiting(): void
    {
        [$session, $waiter] = $this->sessionWithOpenVacancy();
        $outsider = $this->client();

        $row = $this->bookingSessions->reserve($outsider->activeCreditBooking()->firstOrFail()->id, $session->id);

        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $waiter->waitlistEntries()->sole()->status);

        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyStatusEnum::FILLED, $vacancy->status);
        $this->assertSame(WaitlistVacancyFilledViaEnum::PUBLIC_BOOKING, $vacancy->filled_via);
        $this->assertNull($vacancy->filled_entry_id);
        $this->assertSame($row->id, $vacancy->filled_booking_session_id);
    }

    #[Test]
    public function a_staff_reservation_records_admin_assign(): void
    {
        [$session, $waiter] = $this->sessionWithOpenVacancy();

        $this->bookingSessions->reserve($waiter->activeCreditBooking()->firstOrFail()->id, $session->id, byAdmin: true);

        $this->assertSame(WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN, WaitlistVacancy::sole()->filled_via);
        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_DIRECTLY, $waiter->waitlistEntries()->sole()->status);
    }

    #[Test]
    public function a_scheduler_batch_add_closes_the_entry_and_fills_the_vacancy(): void
    {
        [$session, $waiter] = $this->sessionWithOpenVacancy();
        $admin = User::factory()->admin()->create();
        $booking = $waiter->activeCreditBooking()->firstOrFail();

        $this->bookingSessions->applyBatch($booking->id, [
            ['class_session_id' => $session->id, 'status' => 'reserved'],
        ], $admin);

        $entry = $waiter->waitlistEntries()->sole();
        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_DIRECTLY, $entry->status);
        $this->assertNotNull($entry->booking_session_id);

        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyStatusEnum::FILLED, $vacancy->status);
        $this->assertSame(WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN, $vacancy->filled_via);
        $this->assertSame($entry->id, $vacancy->filled_entry_id);
    }

    #[Test]
    public function a_walk_in_fills_the_vacancy_as_admin_assign(): void
    {
        [$session, $waiter] = $this->sessionWithOpenVacancy();
        $admin = User::factory()->admin()->create();

        $this->bookingSessions->oneTimeAttend($waiter->id, $session->id, $admin->id);

        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_DIRECTLY, $waiter->waitlistEntries()->sole()->status);
        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyStatusEnum::FILLED, $vacancy->status);
        $this->assertSame(WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN, $vacancy->filled_via);
    }

    #[Test]
    public function taking_an_urgent_seat_clears_the_urgent_flag(): void
    {
        // Starts in 1h: any vacancy is urgent.
        [$session] = $this->sessionWithOpenVacancy(StudioTime::now()->addHour());
        $this->assertTrue(WaitlistVacancy::sole()->isUrgent());

        $this->bookingSessions->reserve($this->client()->activeCreditBooking()->firstOrFail()->id, $session->id);

        $this->assertFalse(WaitlistVacancy::query()->open()->where('mode', 'urgent')->exists());
    }

    #[Test]
    public function only_as_many_vacancies_fill_as_seats_were_taken(): void
    {
        $session = $this->classSessionAt(2);
        $holderA = $this->client();
        $holderB = $this->client();
        $reservationA = $this->reserve($session, $holderA);
        $reservationB = $this->reserve($session, $holderB);
        $this->waiting($session);
        $this->waiting($session);

        $this->bookingSessions->cancel($reservationA->id, $holderA);
        $this->bookingSessions->cancel($reservationB->id, $holderB);
        $this->assertSame(2, WaitlistVacancy::query()->open()->count());

        $this->bookingSessions->reserve($this->client()->activeCreditBooking()->firstOrFail()->id, $session->id);

        $vacancies = WaitlistVacancy::query()->orderBy('id')->get();
        $this->assertSame(WaitlistVacancyStatusEnum::FILLED, $vacancies[0]->status, 'the oldest vacancy is the one taken');
        $this->assertSame(WaitlistVacancyStatusEnum::OPEN, $vacancies[1]->status);
    }

    #[Test]
    public function a_booking_with_free_seats_to_spare_leaves_vacancies_open(): void
    {
        [$session] = $this->sessionWithOpenVacancy();
        $session->update(['total_spots' => 3]);

        $this->bookingSessions->reserve($this->client()->activeCreditBooking()->firstOrFail()->id, $session->id);

        $this->assertSame(WaitlistVacancyStatusEnum::OPEN, WaitlistVacancy::sole()->status);
    }
}
