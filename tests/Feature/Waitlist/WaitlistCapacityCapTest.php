<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\Language;
use App\Models\User;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A session's waitlist holds at most as many live entries (waiting + offered) as the session has spots.
 */
final class WaitlistCapacityCapTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
    }

    #[Test]
    public function the_api_refuses_a_join_beyond_the_session_capacity(): void
    {
        $session = $this->fullSession(2);
        $this->waiting($session);
        $this->waiting($session, null, ['status' => WaitlistEntryStatusEnum::OFFERED->value]);
        Sanctum::actingAs($this->client());

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_FULL')
            ->assertJsonPath('message', __('waitlist.errors.WAITLIST_FULL'));
    }

    #[Test]
    public function the_refusal_is_in_arabic_for_an_arabic_client(): void
    {
        $session = $this->fullSession(1);
        $this->waiting($session);
        Sanctum::actingAs($this->client());

        $this->withHeader('x-locale', 'ar')
            ->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_FULL')
            ->assertJsonPath('message', trans('waitlist.errors.WAITLIST_FULL', [], 'ar'));
    }

    #[Test]
    public function closed_entries_do_not_count_and_leaving_frees_a_place(): void
    {
        $session = $this->fullSession(1);
        $this->waiting($session, null, ['status' => WaitlistEntryStatusEnum::DECLINED->value, 'resolved_at' => now()]);
        $stayer = $this->waiting($session);
        $client = $this->client();
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->assertStatus(422);

        $stayer->update(['status' => WaitlistEntryStatusEnum::LEFT->value, 'resolved_at' => now()]);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->assertCreated();
    }

    #[Test]
    public function a_client_already_waiting_hears_that_first_not_that_it_is_full(): void
    {
        $session = $this->fullSession(1);
        $client = $this->client();
        $this->waiting($session, $client);
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'ALREADY_ON_WAITLIST');
    }

    #[Test]
    public function the_cap_follows_each_sessions_own_capacity(): void
    {
        $small = $this->fullSession(8);
        $large = $this->fullSession(20, now()->addWeek()->setTime(9, 0)->toImmutable());
        foreach (range(1, 8) as $ignored) {
            $this->waiting($small);
        }
        foreach (range(1, 8) as $ignored) {
            $this->waiting($large);
        }
        Sanctum::actingAs($this->client());

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $small->id])->assertStatus(422)->assertJsonPath('code', 'WAITLIST_FULL');
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $large->id])->assertCreated();
    }

    #[Test]
    public function raising_the_capacity_reopens_the_waitlist(): void
    {
        $session = $this->fullSession(1);
        $this->waiting($session);
        $client = $this->client();
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->assertStatus(422);

        // Fixture shortcut: a raised capacity with the seat still taken (the new seat would otherwise be offered).
        $session->update(['total_spots' => 2]);
        $this->reserve($session);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id])->assertCreated();
    }

    #[Test]
    public function session_cards_expose_the_cap_and_the_blocker(): void
    {
        $session = $this->fullSession(2);
        $this->waiting($session);
        $this->waiting($session);
        $client = $this->client();

        $card = app(WaitlistService::class)->sessionCards([$session->refresh()], $client->id)[$session->id];

        $this->assertFalse($card['can_join']);
        $this->assertSame('waitlist_full', $card['join_blocker']);
        $this->assertSame(2, $card['count']);
        $this->assertSame(2, $card['max_entries']);
    }

    #[Test]
    public function staff_get_the_same_refusal_in_their_own_voice_and_the_tab_hides_the_form(): void
    {
        $session = $this->fullSession(1);
        $this->waiting($session);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson("/admin/operations/schedule/{$session->id}/waitlist")
            ->assertOk()
            ->assertJsonPath('data.can_add', false)
            ->assertJsonPath('data.waitlist_full', true)
            ->assertJsonPath('data.max_entries', 1);

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist", ['user_id' => $this->client()->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_FULL')
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.WAITLIST_FULL'));
    }
}
