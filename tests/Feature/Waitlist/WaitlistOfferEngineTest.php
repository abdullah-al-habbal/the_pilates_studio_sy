<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistOfferStatusEnum;
use App\Enums\Waitlist\WaitlistSessionStateEnum;
use App\Enums\Waitlist\WaitlistVacancyFilledViaEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\ClassSession;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WaitlistOffer;
use App\Models\WaitlistVacancy;
use App\Notifications\WaitlistNotification;
use App\Services\BookingSession\BookingSessionService;
use App\Services\Waitlist\WaitlistOfferService;
use App\Services\Waitlist\WaitlistService;
use App\Support\Time\StudioTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WaitlistOfferEngineTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Model::preventAccessingMissingAttributes();
        Notification::fake();
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
    }

    protected function tearDown(): void
    {
        Model::preventAccessingMissingAttributes(false);
        parent::tearDown();
    }

    /**
     * @return array{0: ClassSession, 1: WaitlistEntry, 2: WaitlistEntry}
     */
    private function freedSeatWithTwoWaiting(int $firstCredits = 4, int $spots = 1): array
    {
        $session = $this->classSessionAt($spots);
        for ($i = 1; $i < $spots; $i++) {
            $this->reserve($session);
        }
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $first = $this->waiting($session, $this->client($firstCredits));
        $second = $this->waiting($session);

        app(BookingSessionService::class)->cancel($reservation->id, $holder);

        return [$session, $first->refresh(), $second->refresh()];
    }

    private function assertNotified(WaitlistEntry $entry, string $type): void
    {
        Notification::assertSentTo($entry->user, WaitlistNotification::class, fn (WaitlistNotification $n): bool => $n->type === $type);
    }

    #[Test]
    public function a_freed_seat_is_offered_to_the_first_waiting_client(): void
    {
        [, $first, $second] = $this->freedSeatWithTwoWaiting();

        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $first->status);
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $second->status);
        $offer = WaitlistOffer::sole();
        $this->assertSame(WaitlistOfferStatusEnum::PENDING, $offer->status);
        $this->assertSame($first->id, (int) $offer->entry_id);
        $this->assertTrue($offer->expires_at->between(now()->addMinutes(29), now()->addMinutes(31)));
        $this->assertNotified($first, 'waitlist_offer');
    }

    #[Test]
    public function a_client_without_credits_is_skipped_and_keeps_their_place(): void
    {
        [, $first, $second] = $this->freedSeatWithTwoWaiting(firstCredits: 0);

        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $first->status);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $second->status);
    }

    #[Test]
    public function accepting_books_the_seat_and_spends_one_credit(): void
    {
        [$session, $first] = $this->freedSeatWithTwoWaiting();
        $booking = $first->user->activeCreditBooking()->firstOrFail();
        Sanctum::actingAs($first->user);

        $this->postJson("/api/v1/waitlists/{$first->id}/accept")
            ->assertCreated()
            ->assertJsonPath('data.entry.status', 'booked')
            ->assertJsonPath('data.booking_session.is_reserved', true);

        $this->assertSame(3, $booking->refresh()->remaining_credits);
        $vacancy = WaitlistVacancy::sole();
        $this->assertSame(WaitlistVacancyStatusEnum::FILLED, $vacancy->status);
        $this->assertSame(WaitlistVacancyFilledViaEnum::WAITLIST_CLAIM, $vacancy->filled_via);
        $this->assertSame(WaitlistOfferStatusEnum::ACCEPTED, WaitlistOffer::sole()->status);
        $this->assertNotified($first, 'waitlist_booked');
    }

    #[Test]
    public function accepting_after_the_deadline_expires_the_offer_and_moves_on(): void
    {
        [, $first, $second] = $this->freedSeatWithTwoWaiting();
        WaitlistOffer::query()->update(['expires_at' => now()->subMinute()]);
        Sanctum::actingAs($first->user);

        $this->postJson("/api/v1/waitlists/{$first->id}/accept")
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_OFFER_EXPIRED');

        $this->assertSame(WaitlistEntryStatusEnum::OFFER_EXPIRED, $first->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $second->refresh()->status);
    }

    #[Test]
    public function accepting_without_an_offer_is_refused(): void
    {
        [, , $second] = $this->freedSeatWithTwoWaiting();
        Sanctum::actingAs($second->user);

        $this->postJson("/api/v1/waitlists/{$second->id}/accept")
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_NO_PENDING_OFFER');
    }

    #[Test]
    public function another_client_cannot_answer_someone_elses_offer(): void
    {
        [, $first] = $this->freedSeatWithTwoWaiting();
        Sanctum::actingAs($this->client());

        $this->postJson("/api/v1/waitlists/{$first->id}/accept")->assertNotFound();
        $this->postJson("/api/v1/waitlists/{$first->id}/decline")->assertNotFound();
    }

    #[Test]
    public function declining_ends_the_entry_and_offers_the_next_client(): void
    {
        [, $first, $second] = $this->freedSeatWithTwoWaiting();
        Sanctum::actingAs($first->user);

        $this->postJson("/api/v1/waitlists/{$first->id}/decline")
            ->assertOk()
            ->assertJsonPath('data.status', 'declined');

        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $second->refresh()->status);
        $this->assertSame(1, WaitlistOffer::query()->where('status', 'pending')->count());
    }

    #[Test]
    public function an_expired_offer_moves_to_the_next_client_on_the_sweep(): void
    {
        [, $first, $second] = $this->freedSeatWithTwoWaiting();
        $this->travel(31)->minutes();

        $result = app(WaitlistService::class)->sweep();

        $this->assertSame(1, $result['offers_expired']);
        $this->assertSame(WaitlistEntryStatusEnum::OFFER_EXPIRED, $first->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $second->refresh()->status);
        $this->assertNotified($first, 'waitlist_offer_expired');
        $this->assertNotified($second, 'waitlist_offer');
    }

    #[Test]
    public function leaving_while_offered_passes_the_seat_on(): void
    {
        [, $first, $second] = $this->freedSeatWithTwoWaiting();
        Sanctum::actingAs($first->user);

        $this->deleteJson("/api/v1/waitlists/{$first->id}")->assertOk();

        $this->assertSame(WaitlistOfferStatusEnum::DECLINED, WaitlistOffer::query()->where('entry_id', $first->id)->sole()->status);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $second->refresh()->status);
    }

    #[Test]
    public function staff_removing_the_offer_holder_passes_the_seat_on(): void
    {
        [$session, $first, $second] = $this->freedSeatWithTwoWaiting();

        app(WaitlistService::class)->removeByAdmin($session->id, $first->id, User::factory()->admin()->create());

        $this->assertSame(WaitlistEntryStatusEnum::REMOVED, $first->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $second->refresh()->status);
        $this->assertNotified($first, 'waitlist_removed');
        Notification::assertNotSentTo($first->user, WaitlistNotification::class, fn (WaitlistNotification $n): bool => $n->type === 'waitlist_offer_withdrawn');
    }

    #[Test]
    public function lowering_capacity_withdraws_the_offer_and_the_client_waits_again(): void
    {
        [$session, $first] = $this->freedSeatWithTwoWaiting();

        DB::transaction(function () use ($session): void {
            $locked = ClassSession::query()->lockForUpdate()->findOrFail($session->id);
            $locked->update(['total_spots' => 0]);
            app(WaitlistService::class)->reconcileVacanciesWithCapacity($locked);
        });

        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $first->refresh()->status);
        $this->assertSame(WaitlistOfferStatusEnum::WITHDRAWN, WaitlistOffer::sole()->status);
        $this->assertSame(0, WaitlistOffer::query()->where('status', 'pending')->count());
        $this->assertNotified($first, 'waitlist_offer_withdrawn');
    }

    #[Test]
    public function cancelling_the_session_closes_the_offer_and_tells_everyone(): void
    {
        [$session, $first, $second] = $this->freedSeatWithTwoWaiting();

        app(WaitlistService::class)->closeForCancelledSession($session->id);

        $this->assertSame(WaitlistEntryStatusEnum::CLOSED_SESSION_CANCELLED, $first->refresh()->status);
        $this->assertSame(WaitlistOfferStatusEnum::WITHDRAWN, WaitlistOffer::sole()->status);
        $this->assertNotified($first, 'waitlist_closed');
        $this->assertNotified($second, 'waitlist_closed');
    }

    #[Test]
    public function a_held_seat_keeps_the_session_full_so_new_clients_can_queue(): void
    {
        [$session] = $this->freedSeatWithTwoWaiting(spots: 3);
        $newcomer = $this->client();

        $this->assertSame(WaitlistSessionStateEnum::OPEN, app(WaitlistService::class)->sessionState($session->refresh()));

        Sanctum::actingAs($newcomer);
        $this->getJson("/api/v1/public/class-sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('data.available_spots', 0)
            ->assertJsonPath('data.held_spots', 1)
            ->assertJsonPath('data.is_full', true)
            ->assertJsonPath('data.waitlist.can_join', true);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertCreated()
            ->assertJsonPath('data.position', 3);
    }

    #[Test]
    public function two_freed_seats_send_two_offers(): void
    {
        $session = $this->classSessionAt(2);
        $holders = [$this->client(), $this->client()];
        $reservations = array_map(fn (User $holder) => $this->reserve($session, $holder), $holders);
        $first = $this->waiting($session);
        $second = $this->waiting($session);
        $third = $this->waiting($session);

        app(BookingSessionService::class)->cancel($reservations[0]->id, $holders[0]);
        app(BookingSessionService::class)->cancel($reservations[1]->id, $holders[1]);

        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $first->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $second->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $third->refresh()->status);
    }

    #[Test]
    public function with_nobody_eligible_the_seat_stays_free_for_anyone(): void
    {
        $session = $this->classSessionAt(1);
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $waiter = $this->waiting($session, $this->client(0));

        app(BookingSessionService::class)->cancel($reservation->id, $holder);

        $this->assertSame(0, WaitlistOffer::count());
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $waiter->refresh()->status);
        $outsider = $this->client();
        app(BookingSessionService::class)->reserve($outsider->activeCreditBooking()->firstOrFail()->id, $session->id);
        $this->assertSame(WaitlistVacancyStatusEnum::FILLED, WaitlistVacancy::sole()->status);
    }

    #[Test]
    public function an_urgent_vacancy_sends_no_client_offer(): void
    {
        $session = $this->classSessionAt(1, StudioTime::now()->addHour());
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $this->waiting($session);

        app(BookingSessionService::class)->cancel($reservation->id, User::factory()->admin()->create(), adminOverride: true);

        $this->assertTrue(WaitlistVacancy::sole()->isUrgent());
        $this->assertSame(0, WaitlistOffer::count());
    }

    #[Test]
    public function the_sweep_turns_a_late_automatic_vacancy_urgent_once(): void
    {
        $session = $this->classSessionAt(1, StudioTime::now()->addMinutes(80));
        $this->waiting($session);
        $vacancy = WaitlistVacancy::factory()->create([
            'class_session_id' => $session->id,
            'mode' => WaitlistVacancyModeEnum::AUTO->value,
        ]);

        app(WaitlistService::class)->sweep();
        $notifiedAt = $vacancy->refresh()->urgent_notified_at;
        $this->travel(1)->minutes();
        app(WaitlistService::class)->sweep();

        $this->assertSame(WaitlistVacancyModeEnum::URGENT, $vacancy->refresh()->mode);
        $this->assertNotNull($notifiedAt);
        $this->assertEquals($notifiedAt, $vacancy->urgent_notified_at);
        $this->assertSame(0, WaitlistOffer::count());
    }

    #[Test]
    public function the_sweep_offers_an_open_seat_that_was_missed(): void
    {
        $session = $this->classSessionAt(1);
        $entry = $this->waiting($session);
        WaitlistVacancy::factory()->create(['class_session_id' => $session->id, 'mode' => WaitlistVacancyModeEnum::AUTO->value]);

        $result = app(WaitlistService::class)->sweep();

        $this->assertSame(1, $result['offers_sent']);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $entry->refresh()->status);
    }

    #[Test]
    public function no_offer_goes_out_for_a_seat_that_is_not_actually_free(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session);
        WaitlistVacancy::factory()->create(['class_session_id' => $session->id, 'mode' => WaitlistVacancyModeEnum::AUTO->value]);

        app(WaitlistOfferService::class)->dispatchOffers($session->id);

        $this->assertSame(0, WaitlistOffer::count());
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $entry->refresh()->status);
    }
}
