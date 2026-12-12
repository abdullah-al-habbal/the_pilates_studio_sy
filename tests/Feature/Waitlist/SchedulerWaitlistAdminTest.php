<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Models\WaitlistVacancy;
use App\Support\Assets\VersionedAsset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Admin scheduler: the session's waitlist tab, adding and removing clients, and the card badges.
 */
final class SchedulerWaitlistAdminTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        $this->actingAs($this->admin);
    }

    #[Test]
    public function the_tab_lists_the_queue_in_order_with_eligibility(): void
    {
        $session = $this->fullSession(3);
        $first = $this->waiting($session);
        $second = $this->waiting($session, $this->client(credits: 0));
        WaitlistVacancy::factory()->create(['class_session_id' => $session->id, 'mode' => WaitlistVacancyModeEnum::URGENT->value]);

        $this->getJson("/admin/scheduler/sessions/{$session->id}/waitlist")
            ->assertOk()
            ->assertJsonPath('data.state', 'open')
            ->assertJsonPath('data.can_add', true)
            ->assertJsonPath('data.open_vacancies', 1)
            ->assertJsonPath('data.has_urgent_vacancy', true)
            ->assertJsonPath('data.entries.0.id', $first->id)
            ->assertJsonPath('data.entries.0.position', 1)
            ->assertJsonPath('data.entries.0.eligible', true)
            ->assertJsonPath('data.entries.0.user.credits', 4)
            ->assertJsonPath('data.entries.1.id', $second->id)
            ->assertJsonPath('data.entries.1.eligible', false);
    }

    #[Test]
    public function an_admin_adds_a_client_who_is_marked_as_added_by_staff(): void
    {
        $session = $this->fullSession();
        $client = $this->client();

        $this->postJson("/admin/scheduler/sessions/{$session->id}/waitlist", ['user_id' => $client->id])
            ->assertCreated();

        $entry = WaitlistEntry::sole();
        $this->assertSame($client->id, $entry->user_id);
        $this->assertSame($this->admin->id, $entry->added_by_admin_id);
    }

    #[Test]
    public function the_same_rules_refuse_an_admin_add_with_a_readable_message(): void
    {
        $session = $this->classSessionAt(2);

        $this->postJson("/admin/scheduler/sessions/{$session->id}/waitlist", ['user_id' => $this->client()->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_NOT_AVAILABLE')
            ->assertJsonPath('errors.waitlist.0', trans_choice('waitlist.states.free_spots', 2, ['count' => 2]));
    }

    #[Test]
    public function an_admin_removes_a_client(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session);

        $this->deleteJson("/admin/scheduler/sessions/{$session->id}/waitlist/{$entry->id}")->assertOk();

        $entry->refresh();
        $this->assertSame(WaitlistEntryStatusEnum::REMOVED, $entry->status);
        $this->assertSame($this->admin->id, $entry->removed_by_admin_id);
    }

    #[Test]
    public function an_entry_of_another_session_cannot_be_removed_through_this_one(): void
    {
        $entry = $this->waiting($this->fullSession());
        $other = $this->fullSession();

        $this->deleteJson("/admin/scheduler/sessions/{$other->id}/waitlist/{$entry->id}")->assertNotFound();
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $entry->refresh()->status);
    }

    #[Test]
    public function clients_cannot_reach_the_admin_endpoints(): void
    {
        $session = $this->fullSession();
        $this->actingAs($this->client());

        $this->getJson("/admin/scheduler/sessions/{$session->id}/waitlist")->assertForbidden();
    }

    #[Test]
    public function the_day_list_carries_the_waitlist_count_and_urgent_flag(): void
    {
        $session = $this->fullSession();
        $this->waiting($session);
        $this->waiting($session);
        WaitlistVacancy::factory()->create(['class_session_id' => $session->id, 'mode' => WaitlistVacancyModeEnum::URGENT->value]);

        $response = $this->getJson('/admin/scheduler/sessions?date=' . $session->date->format('Y-m-d') . '&page=1&per_page=10')->assertOk();

        $card = collect($response->json('data.items') ?? $response->json('data.data') ?? $response->json('data'))
            ->firstWhere('id', $session->id);
        $this->assertNotNull($card, 'session card missing from the day list');
        $this->assertSame(2, $card['waitlist_count']);
        $this->assertTrue($card['has_urgent_vacancy']);

        $this->getJson("/admin/scheduler/sessions/{$session->id}")
            ->assertOk()
            ->assertJsonPath('data.waitlist_count', 2);
    }

    #[Test]
    public function the_scheduler_page_loads_the_versioned_waitlist_script_and_its_strings(): void
    {
        $html = $this->get('/admin/scheduler')->assertOk()->getContent();

        $this->assertStringContainsString(VersionedAsset::url('js/scheduler/waitlist.js'), $html);
        $this->assertStringContainsString('tab-btn-waitlist', $html);
        $this->assertStringContainsString('waitlist_ui.urgent_badge', $html);
    }
}
