<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Commands\Admin\Operations\Schedule\UpdateSessionCapacityCommand;
use App\Commands\ApplyCapacityToFutureSessionsCommand;
use App\Enums\Waitlist\WaitlistVacancyCloseReasonEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancySourceEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Handlers\Admin\Operations\Schedule\UpdateSessionCapacityHandler;
use App\Handlers\ApplyCapacityToFutureSessionsHandler;
use App\Models\User;
use App\Models\WaitlistVacancy;
use App\Notifications\UrgentVacancyNotification;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\BookingSession\BookingSessionService;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification as NotificationRow;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Seats that free up while clients wait become vacancies: automatic when there is time for offers,
 * urgent (admins alerted) when there is not.
 */
final class WaitlistSeatEventsTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private BookingSessionService $bookingSessions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bookingSessions = app(BookingSessionService::class);
    }

    #[Test]
    public function a_client_cancellation_far_from_class_opens_an_automatic_vacancy(): void
    {
        $session = $this->classSessionAt(1);
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $this->waiting($session);

        $this->bookingSessions->cancel($reservation->id, $holder);

        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyModeEnum::AUTO, $vacancy->mode);
        $this->assertSame(WaitlistVacancyStatusEnum::OPEN, $vacancy->status);
        $this->assertSame(WaitlistVacancySourceEnum::CANCELLATION, $vacancy->source);
        $this->assertSame($reservation->id, $vacancy->freed_by_booking_session_id);
        $this->assertSame(1, $vacancy->waiting_count_at_open);
        // 1 eligible × 30 min + 60 min travel.
        $this->assertSame(90, $vacancy->required_minutes_at_open);
        $this->assertNull($vacancy->urgent_notified_at);
    }

    #[Test]
    public function a_cancellation_close_to_class_opens_an_urgent_vacancy_and_alerts_the_admins_once(): void
    {
        $admin = User::factory()->admin()->create();
        $mainAdmin = User::factory()->mainAdmin()->create();
        // Starts in 2h. Three eligible waiting: 3 × 30 + 60 = 150 min needed > 120 left.
        $session = $this->classSessionAt(1, StudioTime::now()->addHours(2));
        $reservation = $this->reserve($session);
        $this->waiting($session);
        $this->waiting($session);
        $this->waiting($session);

        $this->bookingSessions->cancel($reservation->id, $admin, adminOverride: true);

        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyModeEnum::URGENT, $vacancy->mode);
        $this->assertSame(150, $vacancy->required_minutes_at_open);
        $this->assertNotNull($vacancy->urgent_notified_at);

        $alerts = NotificationRow::query()->where('type', UrgentVacancyNotification::class)->get();
        $this->assertCount(2, $alerts);
        $this->assertEqualsCanonicalizing([$admin->id, $mainAdmin->id], $alerts->pluck('notifiable_id')->all());
        $this->assertStringContainsString('Urgent', $alerts->first()->data['title']);
    }

    #[Test]
    public function the_time_rule_counts_only_clients_who_could_take_the_seat(): void
    {
        $admin = User::factory()->admin()->create();
        // Starts in 2h. Three waiting but only one has credits: 1 × 30 + 60 = 90 < 120 → automatic.
        $session = $this->classSessionAt(1, StudioTime::now()->addHours(2));
        $reservation = $this->reserve($session);
        $this->waiting($session);
        $this->waiting($session, $this->client(credits: 0));
        $this->waiting($session, $this->client(credits: 0));

        $this->bookingSessions->cancel($reservation->id, $admin, adminOverride: true);

        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyModeEnum::AUTO, $vacancy->mode);
        $this->assertSame(90, $vacancy->required_minutes_at_open);
        $this->assertSame(3, $vacancy->waiting_count_at_open);
    }

    #[Test]
    public function nobody_waiting_means_no_vacancy(): void
    {
        $session = $this->classSessionAt(1);
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);

        $this->bookingSessions->cancel($reservation->id, $holder);

        $this->assertSame(0, WaitlistVacancy::count());
    }

    #[Test]
    public function deleting_a_reservation_from_the_admin_opens_a_vacancy(): void
    {
        $session = $this->classSessionAt(1);
        $reservation = $this->reserve($session);
        $this->waiting($session);

        $this->bookingSessions->deleteReservation($reservation);

        $this->assertSame(WaitlistVacancySourceEnum::RESERVATION_DELETED, WaitlistVacancy::sole()->source);
    }

    #[Test]
    public function raising_capacity_opens_one_vacancy_per_new_seat_up_to_the_number_waiting(): void
    {
        $session = $this->fullSession(1);
        $this->waiting($session);
        $this->waiting($session);

        $this->updateCapacity($session->id, 5);

        $this->assertSame(2, WaitlistVacancy::query()->where('source', WaitlistVacancySourceEnum::CAPACITY_RAISE->value)->count());
    }

    #[Test]
    public function lowering_capacity_withdraws_the_newest_vacancies_first(): void
    {
        $session = $this->fullSession(1);
        $this->waiting($session);
        $this->waiting($session);
        $this->updateCapacity($session->id, 3);
        [$older, $newer] = WaitlistVacancy::query()->orderBy('id')->get()->all();

        $this->updateCapacity($session->id, 2);

        $this->assertSame(WaitlistVacancyStatusEnum::OPEN, $older->refresh()->status);
        $this->assertSame(WaitlistVacancyStatusEnum::WITHDRAWN, $newer->refresh()->status);
        $this->assertSame(WaitlistVacancyCloseReasonEnum::CAPACITY_REDUCED, $newer->close_reason);
    }

    #[Test]
    public function capacity_still_cannot_drop_below_the_reserved_count(): void
    {
        $session = $this->fullSession(2);

        $this->expectException(ValidationException::class);

        $this->updateCapacity($session->id, 1);
    }

    #[Test]
    public function applying_a_class_capacity_to_future_sessions_opens_vacancies_too(): void
    {
        $session = $this->fullSession(1);
        $this->waiting($session);

        app(ApplyCapacityToFutureSessionsHandler::class)->handle(
            new ApplyCapacityToFutureSessionsCommand(classId: $session->class_id, capacity: 2, reason: 'test'),
        );

        $this->assertSame(2, $session->refresh()->total_spots);
        $this->assertSame(1, WaitlistVacancy::count());
    }

    #[Test]
    public function the_walk_in_reserved_count_ignores_cancelled_reservations(): void
    {
        $session = $this->classSessionAt(2);
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $this->reserve($session);
        $this->bookingSessions->cancel($reservation->id, $holder);

        $this->assertSame(1, app(ClassSessionEloquentRepository::class)->countReserved($session->id));
    }

    private function updateCapacity(int $sessionId, int $capacity): void
    {
        app(UpdateSessionCapacityHandler::class)->handle(
            new UpdateSessionCapacityCommand(sessionId: $sessionId, capacity: $capacity, reason: 'test'),
        );
    }
}
