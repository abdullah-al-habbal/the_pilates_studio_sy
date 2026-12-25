<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Http\Middleware\EnsureActivePackageMiddleware;
use App\Http\Middleware\MobileAppVersion\CheckAppVersionMiddleware;
use App\Models\ClassSession;
use App\Models\Language;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;
use App\Support\Time\StudioTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One client cannot wait for two sessions that overlap in time, unless they replace the earlier entry.
 */
final class WaitlistTimeConflictTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        $this->withoutMiddleware([CheckAppVersionMiddleware::class, EnsureActivePackageMiddleware::class]);
    }

    private function at(int $hour, int $minute = 0, int $plusDays = 7): CarbonImmutable
    {
        return StudioTime::now()->addDays($plusDays)->setTime($hour, $minute);
    }

    /** @return array{0: ClassSession, 1: ClassSession, 2: User, 3: WaitlistEntry} */
    private function overlappingPair(): array
    {
        $first = $this->fullSession(2, $this->at(16));
        $second = $this->fullSession(2, $this->at(16, 30));
        $client = $this->client();
        $entry = $this->waiting($first, $client);

        return [$first, $second, $client, $entry];
    }

    #[Test]
    public function an_overlapping_join_is_refused_with_the_conflicting_session_named(): void
    {
        [$first, $second, $client, $entry] = $this->overlappingPair();
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $second->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'WAITLIST_TIME_CONFLICT')
            ->assertJsonPath('errors.conflict.entry_id', $entry->id)
            ->assertJsonPath('errors.conflict.class_session_id', $first->id)
            ->assertJsonPath('errors.conflict.start_time', '16:00')
            ->assertJsonPath('errors.conflict.end_time', '17:00')
            ->assertJsonPath('errors.conflict.class_title', (string) $first->class->title);

        $this->assertDatabaseMissing('waitlist_entries', ['class_session_id' => $second->id, 'user_id' => $client->id]);
    }

    #[Test]
    public function the_message_names_the_session_in_english_and_arabic(): void
    {
        [$first, $second, $client] = $this->overlappingPair();
        Sanctum::actingAs($client);
        $title = (string) $first->class->title;

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $second->id])
            ->assertStatus(409)
            ->assertJsonPath('message', __('waitlist.errors.WAITLIST_TIME_CONFLICT', ['class' => $title, 'time' => $this->at(16)->format('Y-m-d') . ' 16:00-17:00']));

        $this->withHeader('x-locale', 'ar')
            ->postJson('/api/v1/waitlists', ['class_session_id' => $second->id])
            ->assertStatus(409)
            ->assertJsonPath('message', trans('waitlist.errors.WAITLIST_TIME_CONFLICT', ['class' => $title, 'time' => $this->at(16)->format('Y-m-d') . ' 16:00-17:00'], 'ar'));
    }

    #[Test]
    public function back_to_back_and_other_day_sessions_do_not_conflict(): void
    {
        $first = $this->fullSession(2, $this->at(16));
        $client = $this->client();
        $this->waiting($first, $client);
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $this->fullSession(2, $this->at(17))->id])->assertCreated();
        $this->postJson('/api/v1/waitlists', ['class_session_id' => $this->fullSession(2, $this->at(16, 0, 8))->id])->assertCreated();
    }

    #[Test]
    public function a_closed_entry_does_not_conflict(): void
    {
        [$first, $second, $client, $entry] = $this->overlappingPair();
        $entry->update(['status' => WaitlistEntryStatusEnum::LEFT->value, 'resolved_at' => now()]);
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $second->id])->assertCreated();
    }

    #[Test]
    public function replace_cancels_the_old_entry_and_joins_the_new_one_together(): void
    {
        [$first, $second, $client, $entry] = $this->overlappingPair();
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $second->id, 'replace_entry_id' => $entry->id])
            ->assertCreated()
            ->assertJsonPath('data.class_session.id', $second->id);

        $this->assertSame(WaitlistEntryStatusEnum::LEFT, $entry->refresh()->status);
        $this->assertDatabaseHas('waitlist_entries', ['class_session_id' => $second->id, 'user_id' => $client->id, 'status' => 'waiting']);
    }

    #[Test]
    public function a_failed_replace_leaves_the_old_entry_untouched(): void
    {
        [$first, $second, $client, $entry] = $this->overlappingPair();
        $this->waiting($second);
        $this->waiting($second);
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $second->id, 'replace_entry_id' => $entry->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_FULL');

        $this->assertTrue($entry->refresh()->isLive());
    }

    #[Test]
    public function a_replace_naming_the_wrong_entry_is_refused_as_a_conflict(): void
    {
        [$first, $second, $client, $entry] = $this->overlappingPair();
        $other = $this->waiting($this->fullSession(2, $this->at(9)), $client);
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $second->id, 'replace_entry_id' => $other->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'WAITLIST_TIME_CONFLICT');

        $this->assertTrue($entry->refresh()->isLive());
        $this->assertTrue($other->refresh()->isLive());
    }

    #[Test]
    public function replace_with_nothing_to_replace_is_a_normal_join(): void
    {
        $session = $this->fullSession(2, $this->at(12));
        Sanctum::actingAs($this->client());

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $session->id, 'replace_entry_id' => 999999])->assertCreated();
    }

    #[Test]
    public function replace_counts_the_freed_slot_against_the_per_client_limit(): void
    {
        $this->setting('waitlist_max_active_per_user', '1');
        [$first, $second, $client, $entry] = $this->overlappingPair();
        Sanctum::actingAs($client);

        $this->postJson('/api/v1/waitlists', ['class_session_id' => $second->id, 'replace_entry_id' => $entry->id])->assertCreated();
        $this->assertSame(1, WaitlistEntry::query()->live()->where('user_id', $client->id)->count());
    }

    #[Test]
    public function session_cards_flag_the_conflict_with_its_metadata(): void
    {
        [$first, $second, $client, $entry] = $this->overlappingPair();

        $card = app(WaitlistService::class)->sessionCards([$second->refresh()], $client->id)[$second->id];

        $this->assertFalse($card['can_join']);
        $this->assertFalse($card['join_eligible']);
        $this->assertSame('time_conflict', $card['join_blocker']);
        $this->assertSame(__('waitlist.errors.WAITLIST_TIME_CONFLICT', [
            'class' => (string) $first->class->title,
            'time' => $this->at(16)->format('Y-m-d') . ' 16:00-17:00',
        ]), $card['join_blocker_message']);
        $this->assertSame($entry->id, $card['conflict']['entry_id']);
    }

    #[Test]
    public function staff_see_the_conflict_and_can_replace(): void
    {
        [$first, $second, $client, $entry] = $this->overlappingPair();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson("/admin/operations/schedule/{$second->id}/waitlist", ['user_id' => $client->id])
            ->assertStatus(409)
            ->assertJsonPath('code', 'WAITLIST_TIME_CONFLICT')
            ->assertJsonPath('errors.conflict.entry_id', $entry->id)
            ->assertJsonPath('errors.waitlist.0', __('waitlist.admin.errors.WAITLIST_TIME_CONFLICT', [
                'class' => (string) $first->class->title,
                'time' => $this->at(16)->format('Y-m-d') . ' 16:00-17:00',
            ]));

        $this->postJson("/admin/operations/schedule/{$second->id}/waitlist", ['user_id' => $client->id, 'replace_entry_id' => $entry->id])
            ->assertCreated();

        $this->assertSame(WaitlistEntryStatusEnum::LEFT, $entry->refresh()->status);
    }
}
