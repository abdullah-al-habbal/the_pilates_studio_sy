<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Mobile API v1: join, leave, show, list, and the waitlist block on class sessions.
 */
final class WaitlistApiTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // Mobile gatekeeping (app version headers, a sellable package) is covered elsewhere.
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
    }

    #[Test]
    public function a_client_joins_a_full_session_and_gets_their_place_in_the_queue(): void
    {
        $session = $this->fullSession(2);
        $first = $this->client();
        $second = $this->client();

        Sanctum::actingAs($first);
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertCreated()
            ->assertJsonPath('data.status', 'waiting')
            ->assertJsonPath('data.status_label', 'On the waitlist')
            ->assertJsonPath('data.position', 1)
            ->assertJsonPath('data.waiting_count', 1)
            ->assertJsonPath('data.class_session.id', $session->id);

        Sanctum::actingAs($second);
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertCreated()
            ->assertJsonPath('data.position', 2)
            ->assertJsonPath('data.waiting_count', 2);
    }

    #[Test]
    public function a_session_with_free_spots_has_no_waitlist(): void
    {
        $session = $this->classSessionAt(2);
        $this->reserve($session);
        Sanctum::actingAs($this->client());

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_NOT_AVAILABLE');
    }

    #[Test]
    public function a_started_or_cancelled_session_has_no_waitlist(): void
    {
        $started = $this->fullSession(1, StudioTime::now()->subMinutes(5));
        $cancelled = $this->fullSession();
        $cancelled->update(['status' => 'cancelled']);
        Sanctum::actingAs($this->client());

        foreach ([$started, $cancelled] as $session) {
            $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
                ->assertStatus(422)
                ->assertJsonPath('code', 'WAITLIST_NOT_AVAILABLE');
        }
    }

    #[Test]
    public function a_client_cannot_join_the_same_waitlist_twice(): void
    {
        $session = $this->fullSession();
        Sanctum::actingAs($this->client());

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->assertCreated();
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'ALREADY_ON_WAITLIST');
    }

    #[Test]
    public function a_client_who_already_holds_a_spot_cannot_join(): void
    {
        $session = $this->classSessionAt(1);
        $client = $this->client();
        $this->reserve($session, $client);
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'ALREADY_RESERVED');
    }

    #[Test]
    public function joining_needs_active_credits_unless_the_setting_allows_it(): void
    {
        $session = $this->fullSession();
        Sanctum::actingAs($this->client(credits: 0));

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_ACTIVE_BOOKING');

        $this->setting('waitlist_join_requires_credits', 'false');

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->assertCreated();
    }

    #[Test]
    public function an_expired_package_does_not_count_as_active_credits(): void
    {
        $session = $this->fullSession();
        Sanctum::actingAs($this->client(bookingAttributes: ['expires_at' => now()->subDay()]));

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_ACTIVE_BOOKING');
    }

    #[Test]
    public function the_number_of_live_waitlists_per_client_is_capped(): void
    {
        $this->setting('waitlist_max_active_per_user', '2');
        $client = $this->client();
        Sanctum::actingAs($client);

        $day = StudioTime::now()->addWeek();
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $this->fullSession(1, $day->setTime(8, 0))->id])->assertCreated();
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $this->fullSession(1, $day->setTime(10, 0))->id])->assertCreated();
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $this->fullSession(1, $day->setTime(12, 0))->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_LIMIT_REACHED');
    }

    #[Test]
    public function joining_inside_the_cancellation_window_follows_the_setting(): void
    {
        $soon = $this->fullSession(1, StudioTime::now()->addHours(5));
        Sanctum::actingAs($this->client());

        $this->setting('waitlist_allow_inside_cancellation_window', 'false');
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $soon->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_NOT_AVAILABLE');

        $this->setting('waitlist_allow_inside_cancellation_window', 'true');
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $soon->id])->assertCreated();
    }

    #[Test]
    public function a_client_leaves_and_the_entry_moves_to_history(): void
    {
        $session = $this->fullSession();
        $client = $this->client();
        $entry = $this->waiting($session, $client);
        Sanctum::actingAs($client);

        $this->deleteJson("/api/v1/waitlists/{$entry->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'left')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.position', null);

        $this->assertNotNull($entry->refresh()->resolved_at);

        $this->deleteJson("/api/v1/waitlists/{$entry->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_ENTRY_CLOSED');
    }

    #[Test]
    public function a_client_cannot_see_or_leave_someone_elses_entry(): void
    {
        $entry = $this->waiting($this->fullSession());
        Sanctum::actingAs($this->client());

        $this->getJson("/api/v1/waitlists/{$entry->id}")->assertNotFound()->assertJsonPath('code', 'WAITLIST_ENTRY_NOT_FOUND');
        $this->deleteJson("/api/v1/waitlists/{$entry->id}")->assertNotFound();
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $entry->refresh()->status);
    }

    #[Test]
    public function rejoining_after_leaving_goes_to_the_end_of_the_queue(): void
    {
        $session = $this->fullSession(2);
        $client = $this->client();
        Sanctum::actingAs($client);

        $first = $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->json('data.id');
        $this->waiting($session);
        $this->deleteJson("/api/v1/waitlists/{$first}")->assertOk();

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertCreated()
            ->assertJsonPath('data.position', 2);
    }

    #[Test]
    public function the_profile_list_splits_active_and_history(): void
    {
        $client = $this->client();
        $this->waiting($this->fullSession(), $client);
        $this->waiting($this->fullSession(), $client, ['status' => WaitlistEntryStatusEnum::CLOSED_NO_VACANCY->value, 'resolved_at' => now()]);
        $this->waiting($this->fullSession(), $client, ['status' => WaitlistEntryStatusEnum::CLOSED_SEAT_TO_OTHER->value, 'resolved_at' => now()]);
        $this->waiting($this->fullSession());
        Sanctum::actingAs($client);

        $response = $this->getJson('/api/v1/waitlists')->assertOk();

        $response->assertJsonCount(1, 'data.active.items')
            ->assertJsonCount(2, 'data.history.items')
            ->assertJsonPath('data.active.meta.total', 1)
            ->assertJsonPath('data.history.meta.total', 2);

        $labels = collect($response->json('data.history.items'))->pluck('status_label')->all();
        $this->assertContains('The class started and no spot opened', $labels);
        $this->assertContains('A spot opened but went to another member', $labels);

        $this->getJson('/api/v1/waitlists?type=history')
            ->assertOk()
            ->assertJsonMissingPath('data.active')
            ->assertJsonCount(2, 'data.history.items');
    }

    #[Test]
    public function labels_follow_the_request_language(): void
    {
        $client = $this->client();
        $entry = $this->waiting($this->fullSession(), $client);
        Sanctum::actingAs($client);
        app()->setLocale('ar');

        $this->getJson("/api/v1/waitlists/{$entry->id}")
            ->assertOk()
            ->assertJsonPath('data.status_label', 'في قائمة الانتظار');
    }

    #[Test]
    public function a_full_session_shows_the_waitlist_and_the_clients_own_place(): void
    {
        $session = $this->fullSession();
        $client = $this->client();
        $this->waiting($session);
        $mine = $this->waiting($session, $client);
        $token = $client->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson("/api/v1/public/class-sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('data.waitlist.available', true)
            ->assertJsonPath('data.waitlist.count', 2)
            ->assertJsonPath('data.waitlist.my_entry.id', $mine->id)
            ->assertJsonPath('data.waitlist.my_entry.position', 2);
    }

    #[Test]
    public function the_session_list_reads_waitlists_with_a_fixed_number_of_queries(): void
    {
        $client = $this->client();
        $sessions = collect(range(1, 4))->map(function () use ($client) {
            $session = $this->fullSession(2);
            $this->waiting($session);
            $this->waiting($session, $client);

            return $session;
        });
        $token = $client->createToken('test')->plainTextToken;

        $waitlistQueries = 0;
        DB::listen(function ($query) use (&$waitlistQueries): void {
            if (str_contains($query->sql, 'waitlist_entries')) {
                $waitlistQueries++;
            }
        });

        $response = $this->withToken($token)
            ->getJson('/api/v1/public/class-sessions?per_page=20')
            ->assertOk();

        foreach ($sessions as $session) {
            $card = collect($response->json('data.data'))->firstWhere('id', $session->id);
            $this->assertSame(2, $card['waitlist']['count']);
            $this->assertSame(2, $card['waitlist']['my_entry']['position']);
        }

        // 3 fixed queries + the client's live entries (conflict check) + one position query per session waited on.
        $this->assertSame(4 + $sessions->count(), $waitlistQueries);
    }

    #[Test]
    public function a_session_with_free_spots_shows_no_waitlist(): void
    {
        $session = $this->classSessionAt(3);

        $this->getJson("/api/v1/public/class-sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('data.waitlist.available', false)
            ->assertJsonPath('data.waitlist.my_entry', null);
    }
}
