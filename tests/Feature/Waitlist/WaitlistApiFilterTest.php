<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\Language;
use App\Models\User;
use App\Models\WaitlistOffer;
use App\Models\WaitlistVacancy;
use App\Services\Waitlist\WaitlistService;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WaitlistApiFilterTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
        $this->me = $this->client();
        Sanctum::actingAs($this->me);
    }

    private function ids(string $query, string $page = 'active'): array
    {
        return collect($this->getJson('/api/v1/waitlists?' . $query)->assertOk()->json("data.{$page}.items"))->pluck('id')->all();
    }

    #[Test]
    public function the_list_filters_by_status_date_class_category_and_offer(): void
    {
        $yoga = $this->fullSession(1, StudioTime::now()->addDays(3)->setTime(10, 0));
        $reformer = $this->fullSession(1, StudioTime::now()->addDays(10)->setTime(10, 0));
        $waiting = $this->waiting($yoga, $this->me);
        $offered = $this->waiting($reformer, $this->me, ['status' => WaitlistEntryStatusEnum::OFFERED->value]);
        WaitlistOffer::factory()->create([
            'entry_id' => $offered->id,
            'vacancy_id' => WaitlistVacancy::factory()->create(['class_session_id' => $reformer->id])->id,
        ]);
        $left = $this->waiting($this->fullSession(), $this->me, ['status' => WaitlistEntryStatusEnum::LEFT->value, 'resolved_at' => now()]);

        $this->assertSame([$offered->id], $this->ids('has_offer=1'));
        $this->assertSame([$waiting->id], $this->ids('has_offer=0'));
        $this->assertSame([$offered->id], $this->ids('status[]=offered'));
        $this->assertSame([$waiting->id], $this->ids('date_to=' . StudioTime::now()->addDays(5)->toDateString()));
        $this->assertSame([$offered->id], $this->ids('date_from=' . StudioTime::now()->addDays(5)->toDateString()));
        $this->assertSame([$waiting->id], $this->ids('class_id=' . $yoga->class_id));
        $this->assertSame([$offered->id], $this->ids('category_id=' . $reformer->class->class_category_id));
        $this->assertSame([$left->id], $this->ids('type=history', 'history'));
        $this->getJson('/api/v1/waitlists?type=active')->assertOk()->assertJsonMissingPath('data.history');
    }

    #[Test]
    public function search_matches_the_class_title_and_instructor_in_english_and_arabic(): void
    {
        $session = $this->fullSession();
        $session->class->update(['title' => ['en' => 'Mat Flow', 'ar' => 'تدفق الحصيرة']]);
        $session->class->instructor->update(['name' => ['en' => 'Lina', 'ar' => 'لينا']]);
        $entry = $this->waiting($session, $this->me);
        // The factory picks random titles ("Mat Essentials" would match the search), so name this one.
        $other = $this->fullSession();
        $other->class->update(['title' => ['en' => 'Barre Burn', 'ar' => 'باري']]);
        $other->class->instructor->update(['name' => ['en' => 'Omar', 'ar' => 'عمر']]);
        $other->class->category->update(['name' => ['en' => 'Reformer', 'ar' => 'ريفورمر']]);
        $this->waiting($other, $this->me);

        $this->assertSame([$entry->id], $this->ids('search=Mat'));
        $this->assertSame([$entry->id], $this->ids('search=' . urlencode('الحصيرة')));
        $this->assertSame([$entry->id], $this->ids('search=' . urlencode('لينا')));
        $this->assertSame([$entry->id], $this->ids('search=Lina'));
    }

    #[Test]
    public function the_list_shows_the_pending_offer_with_its_countdown(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session, $this->me, ['status' => WaitlistEntryStatusEnum::OFFERED->value]);
        WaitlistOffer::factory()->create([
            'entry_id' => $entry->id,
            'vacancy_id' => WaitlistVacancy::factory()->create(['class_session_id' => $session->id])->id,
            'expires_at' => now()->addMinutes(10),
        ]);

        $item = $this->getJson('/api/v1/waitlists?type=active')->assertOk()->json('data.active.items.0');

        $this->assertSame('offered', $item['status']);
        $this->assertNotNull($item['offer']['expires_at']);
        $this->assertGreaterThan(500, $item['offer']['seconds_remaining']);
        $this->assertSame(1, $item['position']);
    }

    #[Test]
    public function the_profile_carries_a_waitlist_summary(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session, $this->me, ['status' => WaitlistEntryStatusEnum::OFFERED->value]);
        WaitlistOffer::factory()->create([
            'entry_id' => $entry->id,
            'vacancy_id' => WaitlistVacancy::factory()->create(['class_session_id' => $session->id])->id,
        ]);
        $this->waiting($this->fullSession(), $this->me);

        foreach (['/api/v1/profiles', '/api/v1/me'] as $url) {
            $this->getJson($url)
                ->assertOk()
                ->assertJsonPath('data.waitlist.active_count', 2)
                ->assertJsonPath('data.waitlist.pending_offers.0.entry_id', $entry->id)
                ->assertJsonPath('data.waitlist.pending_offers.0.class_session_id', $session->id);
        }
    }

    #[Test]
    public function session_cards_say_whether_the_client_can_join_and_why_not(): void
    {
        $blocker = fn (int $sessionId): ?string => $this->getJson("/api/v1/public/class-sessions/{$sessionId}")->assertOk()->json('data.waitlist.join_blocker');

        $open = $this->fullSession();
        $this->assertNull($blocker($open->id));
        $this->getJson("/api/v1/public/class-sessions/{$open->id}")
            ->assertJsonPath('data.waitlist.can_join', true)
            ->assertJsonPath('data.waitlist.join_eligible', true)
            ->assertJsonPath('data.waitlist.join_blocker', null)
            ->assertJsonPath('data.waitlist.join_blocker_message', null);

        $this->assertSame('free_spots', $blocker($this->classSessionAt(2)->id));

        $mine = $this->fullSession();
        $this->waiting($mine, $this->me);
        $this->getJson("/api/v1/public/class-sessions/{$mine->id}")
            ->assertJsonPath('data.waitlist.join_eligible', false)
            ->assertJsonPath('data.waitlist.join_blocker', 'already_waiting')
            ->assertJsonPath('data.waitlist.join_blocker_message', __('waitlist.errors.ALREADY_ON_WAITLIST'));

        $reserved = $this->fullSession(2);
        $this->reserve($reserved, $this->me);
        $this->getJson("/api/v1/public/class-sessions/{$reserved->id}")
            ->assertJsonPath('data.waitlist.join_eligible', false)
            ->assertJsonPath('data.waitlist.join_blocker', 'already_reserved')
            ->assertJsonPath('data.waitlist.join_blocker_message', __('waitlist.errors.ALREADY_RESERVED'));

        $this->me->update(['status' => UserStatusEnum::FROZEN->value]);
        $frozenCard = app(WaitlistService::class)->sessionCards([$open->refresh()], $this->me->id)[$open->id];
        $this->assertFalse($frozenCard['join_eligible']);
        $this->assertSame('frozen', $frozenCard['join_blocker']);
        $this->assertSame(__('waitlist.errors.FROZEN_USER'), $frozenCard['join_blocker_message']);

        $this->me->update(['status' => UserStatusEnum::DEACTIVATED->value]);
        $deactivatedCard = app(WaitlistService::class)->sessionCards([$open->refresh()], $this->me->id)[$open->id];
        $this->assertFalse($deactivatedCard['join_eligible']);
        $this->assertSame('deactivated', $deactivatedCard['join_blocker']);
        $this->assertSame(__('waitlist.errors.DEACTIVATED_USER'), $deactivatedCard['join_blocker_message']);

        $broke = $this->client(0);
        Sanctum::actingAs($broke);
        $this->getJson("/api/v1/public/class-sessions/{$open->id}")
            ->assertJsonPath('data.waitlist.can_join', false)
            ->assertJsonPath('data.waitlist.join_eligible', false)
            ->assertJsonPath('data.waitlist.join_blocker', 'no_credits')
            ->assertJsonPath('data.waitlist.join_blocker_message', __('waitlist.errors.NO_ACTIVE_BOOKING'));

        $this->withHeader('x-locale', 'ar')
            ->getJson("/api/v1/public/class-sessions/{$open->id}")
            ->assertJsonPath('data.waitlist.join_blocker_message', __('waitlist.errors.NO_ACTIVE_BOOKING', [], 'ar'));

        $expired = $this->client(bookingAttributes: ['expires_at' => now()->subDay()]);
        Sanctum::actingAs($expired);
        $this->getJson("/api/v1/public/class-sessions/{$open->id}")
            ->assertJsonPath('data.waitlist.join_eligible', false)
            ->assertJsonPath('data.waitlist.join_blocker', 'no_credits');

        $cancelledReservationSession = $this->fullSession(2);
        $cancelledReservationClient = $this->client();
        $cancelledReservation = $this->reserve($cancelledReservationSession, $cancelledReservationClient);
        $cancelledReservation->update(['status' => BookingSessionStatusEnum::CANCELLED->value]);
        Sanctum::actingAs($cancelledReservationClient);
        $this->getJson("/api/v1/public/class-sessions/{$cancelledReservationSession->id}")
            ->assertJsonPath('data.waitlist.join_eligible', true)
            ->assertJsonPath('data.waitlist.join_blocker', null);
    }

    #[Test]
    public function the_session_list_reports_the_join_limit(): void
    {
        $this->setting('waitlist_max_active_per_user', '1');
        $day = StudioTime::now()->addWeek();
        $this->waiting($this->fullSession(1, $day->setTime(8, 0)), $this->me);
        $open = $this->fullSession(1, $day->setTime(11, 0));

        $this->getJson("/api/v1/public/class-sessions/{$open->id}")
            ->assertOk()
            ->assertJsonPath('data.waitlist.can_join', false)
            ->assertJsonPath('data.waitlist.join_eligible', false)
            ->assertJsonPath('data.waitlist.join_blocker', 'limit_reached')
            ->assertJsonPath('data.waitlist.join_blocker_message', __('waitlist.errors.WAITLIST_LIMIT_REACHED'));
    }
}
