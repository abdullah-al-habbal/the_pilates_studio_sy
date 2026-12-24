<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Models\User;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WaitlistScreenTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private const URL = '/admin/operations/records/waitlist';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, mixed>  $query
     *
     * @return list<int>
     */
    private function ids(array $query = []): array
    {
        $ids = array_column($this->getJson(self::URL . '?' . http_build_query($query))->assertOk()->json('data'), 'id');
        sort($ids);

        return $ids;
    }

    #[Test]
    public function the_list_searches_by_client_and_class_and_filters(): void
    {
        $session = $this->fullSession(1, StudioTime::now()->addDays(2)->setTime(9, 0));
        $session->class->update(['title' => ['en' => 'Reformer Basics', 'ar' => 'أساسيات الريفورمر']]);
        $nour = $this->client();
        $nour->update(['fullname' => 'Nour Haddad', 'phone_number' => '0991112223']);
        $entry = $this->waiting($session, $nour, ['added_by_admin_id' => auth()->id()]);
        $other = $this->waiting($this->fullSession(1, StudioTime::now()->addDays(9)->setTime(9, 0)));
        $closed = $this->waiting($this->fullSession(), null, ['status' => WaitlistEntryStatusEnum::LEFT->value, 'resolved_at' => now()]);

        $this->assertSame([$entry->id, $other->id, $closed->id], $this->ids());
        $this->assertSame([$entry->id], $this->ids(['search' => 'Nour']));
        $this->assertSame([$entry->id], $this->ids(['search' => '0991112223']));
        $this->assertSame([$entry->id], $this->ids(['search' => 'الريفورمر']));
        $this->assertSame([$entry->id, $other->id], $this->ids(['filters' => ['live' => 'live']]));
        $this->assertSame([$closed->id], $this->ids(['filters' => ['status' => WaitlistEntryStatusEnum::LEFT->value]]));
        $this->assertSame([$entry->id], $this->ids(['filters' => ['staff' => 'yes']]));
        $this->assertNotContains($entry->id, $this->ids(['filters' => ['from' => StudioTime::now()->addDays(5)->toDateString()]]));
        $this->assertSame([$entry->id], $this->ids(['filters' => ['category' => $session->class->class_category_id]]));
    }

    #[Test]
    public function staff_remove_a_client_from_the_list(): void
    {
        $entry = $this->waiting($this->fullSession());

        $this->postJson(self::URL . "/{$entry->id}/remove")->assertOk();

        $this->assertSame(WaitlistEntryStatusEnum::REMOVED, $entry->refresh()->status);
    }

    #[Test]
    public function staff_assign_a_free_seat_and_a_refusal_is_explained(): void
    {
        $free = $this->waiting($this->classSessionAt(1));
        $broke = $this->waiting($this->classSessionAt(1), $this->client(0));
        $full = $this->waiting($this->fullSession());

        $this->assertNotContains('assign', array_column($this->getJson(self::URL . "/{$full->id}")->json('data.actions'), 'key'));
        $this->postJson(self::URL . "/{$free->id}/assign")->assertOk()->assertJsonPath('message', __('waitlist.admin.assigned'));
        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_BY_ADMIN, $free->refresh()->status);

        $this->postJson(self::URL . "/{$broke->id}/assign")->assertStatus(422)
            ->assertJsonPath('message', __('waitlist.admin.errors.NO_ACTIVE_BOOKING'));
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $broke->refresh()->status);
    }
}
