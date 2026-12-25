<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Models\Language;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Client Workspace: the Waitlists button (live count) and the client's waitlist list with per-status actions.
 */
final class ClientWorkspaceWaitlistsTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Language::factory()->create(['code' => 'en', 'is_active' => true, 'is_default' => true]);
        Language::factory()->create(['code' => 'ar', 'is_active' => true, 'is_default' => false]);
        $this->actingAs(User::factory()->admin()->create());
    }

    #[Test]
    public function details_report_the_number_of_live_waitlist_entries(): void
    {
        $client = $this->client();
        $this->getJson("/admin/operations/clients/{$client->id}/details")->assertOk()->assertJsonPath('data.live_waitlist_count', 0);

        $this->waiting($this->fullSession(), $client);
        $this->waiting($this->fullSession(), $client, ['status' => WaitlistEntryStatusEnum::LEFT->value]);

        $this->getJson("/admin/operations/clients/{$client->id}/details")->assertOk()->assertJsonPath('data.live_waitlist_count', 1);
    }

    #[Test]
    public function live_entries_can_be_removed_and_closed_ones_have_no_actions(): void
    {
        $client = $this->client();
        $live = $this->waiting($this->fullSession(), $client);
        $closed = $this->waiting($this->fullSession(), $client, ['status' => WaitlistEntryStatusEnum::DECLINED->value, 'resolved_at' => now()]);

        $response = $this->getJson("/admin/operations/clients/{$client->id}/waitlists")->assertOk();

        $response->assertJsonPath('data.live.0.id', $live->id)
            ->assertJsonPath('data.live.0.actions', ['remove'])
            ->assertJsonPath('data.live.0.status_label', __('waitlist.admin.statuses.waiting'))
            ->assertJsonPath('data.live.0.position', 1)
            ->assertJsonPath('data.history.0.id', $closed->id)
            ->assertJsonPath('data.history.0.actions', [])
            ->assertJsonPath('data.history.0.status_label', __('waitlist.admin.statuses.declined'));

        $this->deleteJson("/admin/operations/schedule/{$live->class_session_id}/waitlist/{$live->id}")->assertOk();

        $after = $this->getJson("/admin/operations/clients/{$client->id}/waitlists")
            ->assertJsonCount(0, 'data.live')
            ->json('data.history');

        $removed = collect($after)->firstWhere('id', $live->id);
        $this->assertSame(WaitlistEntryStatusEnum::REMOVED->value, $removed['status']);
        $this->assertSame([], $removed['actions']);
    }

    #[Test]
    public function only_the_requested_clients_entries_are_returned(): void
    {
        $client = $this->client();
        $this->waiting($this->fullSession(), $this->client());

        $this->getJson("/admin/operations/clients/{$client->id}/waitlists")
            ->assertOk()
            ->assertJsonCount(0, 'data.live');
    }

    #[Test]
    public function a_non_client_or_unknown_id_is_rejected(): void
    {
        $this->getJson('/admin/operations/clients/999999/waitlists')->assertStatus(422);
        $this->getJson('/admin/operations/clients/abc/waitlists')->assertNotFound();
    }

    #[Test]
    public function every_status_has_an_english_and_arabic_admin_label(): void
    {
        foreach (WaitlistEntryStatusEnum::cases() as $status) {
            foreach (['en', 'ar'] as $locale) {
                $key = "waitlist.admin.statuses.{$status->value}";
                $this->assertNotSame($key, trans($key, [], $locale), "{$locale} {$key}");
            }
        }
    }
}
