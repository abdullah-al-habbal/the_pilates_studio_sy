<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\AppSetting;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Language;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The waitlist is always on. What decides whether a session takes new clients is its state, which
 * the scheduler's waitlist tab shows (with the reason) and which every add/join enforces.
 */
final class SchedulerWaitlistStatesTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Mobile gatekeeping (app version headers, a sellable package) is covered elsewhere.
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    // ─── Always on ───────────────────────────────────────────────────────────

    #[Test]
    public function there_is_no_setting_that_switches_the_waitlist_off(): void
    {
        $this->assertFalse(AppSetting::query()->where('key', 'waitlist_enabled')->exists());
        $this->assertFalse(collect(config('app_settings.defaults'))->contains('key', 'waitlist_enabled'));

        $session = $this->fullSession();
        Sanctum::actingAs($this->client());

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->assertCreated();
    }

    // ─── Tab: one state per scenario ─────────────────────────────────────────

    #[Test]
    public function a_full_session_is_open_and_the_admin_can_add(): void
    {
        $session = $this->fullSession(2);

        $this->tab($session)
            ->assertJsonPath('data.state', 'open')
            ->assertJsonPath('data.can_add', true)
            ->assertJsonPath('data.capacity', 2)
            ->assertJsonPath('data.free_spots', 0)
            ->assertJsonPath('data.state_message', __('waitlist.states.open'));
    }

    #[Test]
    public function a_session_with_one_free_spot_says_so_and_hides_the_add_form(): void
    {
        $session = $this->classSessionAt(2);
        $this->reserve($session);

        $this->tab($session)
            ->assertJsonPath('data.state', 'free_spots')
            ->assertJsonPath('data.can_add', false)
            ->assertJsonPath('data.free_spots', 1)
            ->assertJsonPath('data.state_message', trans_choice('waitlist.states.free_spots', 1, ['count' => 1]));
    }

    #[Test]
    public function an_empty_session_reports_every_free_spot(): void
    {
        $session = $this->classSessionAt(3);

        $this->tab($session)
            ->assertJsonPath('data.state', 'free_spots')
            ->assertJsonPath('data.free_spots', 3)
            ->assertJsonPath('data.state_message', trans_choice('waitlist.states.free_spots', 3, ['count' => 3]));
    }

    #[Test]
    public function free_spots_with_clients_still_waiting_tell_staff_to_offer_them_first(): void
    {
        // Was full with a queue; one seat freed since.
        $session = $this->classSessionAt(2);
        $this->reserve($session);
        $this->waiting($session);
        $this->waiting($session);

        $this->tab($session)
            ->assertJsonPath('data.state', 'free_spots')
            ->assertJsonPath('data.can_add', false)
            ->assertJsonCount(2, 'data.entries')
            ->assertJsonPath('data.state_message', trans_choice('waitlist.states.free_spots_with_queue', 1, ['count' => 1, 'waiting' => 2]));
    }

    #[Test]
    public function a_started_session_is_closed(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->subMinutes(10));

        $this->tab($session)
            ->assertJsonPath('data.state', 'started')
            ->assertJsonPath('data.can_add', false)
            ->assertJsonPath('data.state_message', __('waitlist.states.started'));
    }

    #[Test]
    public function a_completed_session_is_closed_as_started(): void
    {
        $session = $this->fullSession();
        $session->update(['status' => ClassSessionStatusEnum::COMPLETED->value]);

        $this->tab($session)->assertJsonPath('data.state', 'started');
    }

    #[Test]
    public function a_cancelled_session_is_closed(): void
    {
        $session = $this->fullSession();
        $session->update(['status' => ClassSessionStatusEnum::CANCELLED->value]);

        $this->tab($session)
            ->assertJsonPath('data.state', 'cancelled')
            ->assertJsonPath('data.can_add', false)
            ->assertJsonPath('data.state_message', __('waitlist.states.cancelled'));
    }

    #[Test]
    public function a_deleted_session_still_opens_and_shows_as_cancelled(): void
    {
        $session = $this->classSessionAt(1);
        $session->delete();

        $this->tab($session)->assertJsonPath('data.state', 'cancelled');
    }

    #[Test]
    public function a_session_of_a_deactivated_class_is_closed(): void
    {
        $session = $this->fullSession();
        Classes::withoutEvents(fn () => Classes::query()->whereKey($session->class_id)->update(['status' => ClassStatusEnum::INACTIVE->value]));

        $this->tab($session)
            ->assertJsonPath('data.state', 'class_inactive')
            ->assertJsonPath('data.state_message', __('waitlist.states.class_inactive'));
    }

    #[Test]
    public function a_session_without_seats_has_no_waitlist(): void
    {
        $session = $this->classSessionAt(1);
        ClassSession::query()->whereKey($session->id)->update(['total_spots' => 0]);

        $this->tab($session)
            ->assertJsonPath('data.state', 'no_capacity')
            ->assertJsonPath('data.can_add', false);
    }

    #[Test]
    public function inside_the_24_hour_window_the_waitlist_closes_only_when_the_setting_says_so(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->addHours(2));

        $this->tab($session)->assertJsonPath('data.state', 'open');

        $this->setting('waitlist_allow_inside_cancellation_window', 'false');

        $this->tab($session)
            ->assertJsonPath('data.state', 'join_window_closed')
            ->assertJsonPath('data.can_add', false)
            ->assertJsonPath('data.state_message', __('waitlist.states.join_window_closed'));
    }

    #[Test]
    public function an_unknown_session_is_a_404(): void
    {
        $this->getJson('/admin/operations/schedule/999999/waitlist')
            ->assertNotFound()
            ->assertJsonPath('code', 'NOT_FOUND');
    }

    #[Test]
    public function the_tab_answers_in_the_admins_language(): void
    {
        $session = $this->classSessionAt(2);

        $this->withSession(['locale' => 'ar'])
            ->getJson("/admin/operations/schedule/{$session->id}/waitlist")
            ->assertOk()
            ->assertJsonPath('data.state_message', trans_choice('waitlist.states.free_spots', 2, ['count' => 2], 'ar'));
    }

    // ─── Admin add: every refusal, in the staff voice ────────────────────────

    #[Test]
    public function adding_to_a_session_with_free_spots_is_refused_with_the_free_spot_message(): void
    {
        $session = $this->classSessionAt(2);
        $this->reserve($session);

        $this->add($session, $this->client())
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_NOT_AVAILABLE')
            ->assertJsonPath('errors.waitlist.0', trans_choice('waitlist.states.free_spots', 1, ['count' => 1]));
    }

    #[Test]
    public function adding_to_a_started_session_is_refused(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->subMinutes(10));

        $this->add($session, $this->client())
            ->assertStatus(422)
            ->assertJsonPath('errors.waitlist.0', __('waitlist.states.started'));
    }

    #[Test]
    public function adding_to_a_cancelled_session_is_refused(): void
    {
        $session = $this->fullSession();
        $session->update(['status' => ClassSessionStatusEnum::CANCELLED->value]);

        $this->add($session, $this->client())
            ->assertStatus(422)
            ->assertJsonPath('errors.waitlist.0', __('waitlist.states.cancelled'));
    }

    #[Test]
    public function adding_to_an_unknown_session_is_refused(): void
    {
        $this->postJson('/admin/operations/schedule/999999/waitlist', ['user_id' => $this->client()->id])
            ->assertStatus(422)
            ->assertJsonPath('errors.waitlist.0', __('waitlist.states.not_found'));
    }

    #[Test]
    public function a_client_who_already_has_a_seat_cannot_be_added(): void
    {
        $session = $this->classSessionAt(1);
        $holder = $this->client();
        $this->reserve($session, $holder);

        $this->add($session, $holder)
            ->assertStatus(422)
            ->assertJsonPath('code', 'ALREADY_RESERVED')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.ALREADY_RESERVED'));
    }

    #[Test]
    public function a_client_already_waiting_cannot_be_added_twice(): void
    {
        $session = $this->fullSession();
        $client = $this->client();
        $this->waiting($session, $client);

        $this->add($session, $client)
            ->assertStatus(422)
            ->assertJsonPath('code', 'ALREADY_ON_WAITLIST')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.ALREADY_ON_WAITLIST'));
    }

    #[Test]
    public function a_client_without_credits_needs_a_package_unless_the_setting_allows_it(): void
    {
        $session = $this->fullSession();
        $client = $this->client(credits: 0);

        $this->add($session, $client)
            ->assertStatus(422)
            ->assertJsonPath('code', 'NO_ACTIVE_BOOKING')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.NO_ACTIVE_BOOKING'));

        $this->setting('waitlist_join_requires_credits', 'false');

        $this->add($session, $client)->assertCreated();
    }

    #[Test]
    public function a_frozen_client_cannot_be_added(): void
    {
        $client = $this->client();
        $client->update(['status' => UserStatusEnum::FROZEN]);

        $this->add($this->fullSession(), $client)
            ->assertStatus(403)
            ->assertJsonPath('code', 'FROZEN_USER')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.FROZEN_USER'));
    }

    #[Test]
    public function a_deactivated_client_cannot_be_added(): void
    {
        $client = $this->client();
        $client->update(['status' => UserStatusEnum::DEACTIVATED]);

        $this->add($this->fullSession(), $client)
            ->assertJsonPath('code', 'DEACTIVATED_USER')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.DEACTIVATED_USER'));
    }

    #[Test]
    public function a_staff_account_cannot_be_added(): void
    {
        $this->add($this->fullSession(), User::factory()->admin()->create())
            ->assertJsonPath('code', 'OPERATION_NOT_ALLOWED')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.OPERATION_NOT_ALLOWED'));
    }

    #[Test]
    public function a_client_at_the_waitlist_limit_cannot_be_added(): void
    {
        $this->setting('waitlist_max_active_per_user', '1');
        $client = $this->client();
        $this->waiting($this->fullSession(), $client);

        $this->add($this->fullSession(), $client)
            ->assertJsonPath('code', 'WAITLIST_LIMIT_REACHED')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.WAITLIST_LIMIT_REACHED'));
    }

    #[Test]
    public function removing_a_client_who_already_left_is_refused_in_the_staff_voice(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session, attributes: [
            'status' => WaitlistEntryStatusEnum::LEFT->value,
            'resolved_at' => now(),
        ]);

        $this->deleteJson("/admin/operations/schedule/{$session->id}/waitlist/{$entry->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_ENTRY_CLOSED')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.WAITLIST_ENTRY_CLOSED'));

        $this->assertSame(WaitlistEntryStatusEnum::LEFT, $entry->refresh()->status);
    }

    // ─── Client API: same rules, client voice, client's language ─────────────

    #[Test]
    public function a_client_joining_a_session_with_free_spots_is_told_in_their_language(): void
    {
        $session = $this->classSessionAt(3);
        Sanctum::actingAs($this->client());

        $this->withHeader('x-locale', 'ar')
            ->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_NOT_AVAILABLE')
            ->assertJsonPath('message', trans_choice('waitlist.states.free_spots', 3, ['count' => 3], 'ar'));

        $this->assertSame(0, WaitlistEntry::count());
    }

    #[Test]
    public function a_client_refusal_uses_the_client_voice(): void
    {
        $session = $this->classSessionAt(1);
        $holder = $this->client();
        $this->reserve($session, $holder);
        Sanctum::actingAs($holder);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'ALREADY_RESERVED')
            ->assertJsonPath('message', __('waitlist.errors.ALREADY_RESERVED'));
    }

    #[Test]
    public function the_session_card_carries_the_waitlist_state(): void
    {
        $open = $this->classSessionAt(2);
        $full = $this->fullSession();

        $this->getJson("/api/v1/public/class-sessions/{$open->id}")
            ->assertJsonPath('data.waitlist.available', false)
            ->assertJsonPath('data.waitlist.state', 'free_spots');

        $this->getJson("/api/v1/public/class-sessions/{$full->id}")
            ->assertJsonPath('data.waitlist.available', true)
            ->assertJsonPath('data.waitlist.state', 'open');
    }

    private function tab(ClassSession $session): TestResponse
    {
        return $this->getJson("/admin/operations/schedule/{$session->id}/waitlist")->assertOk();
    }

    private function add(ClassSession $session, User $client): TestResponse
    {
        return $this->postJson("/admin/operations/schedule/{$session->id}/waitlist", ['user_id' => $client->id]);
    }
}
