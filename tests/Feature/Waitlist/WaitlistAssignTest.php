<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\UserStatusEnum;
use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Enums\Waitlist\WaitlistVacancyFilledViaEnum;
use App\Models\User;
use App\Models\WaitlistVacancy;
use App\Services\BookingSession\BookingSessionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class WaitlistAssignTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        Model::preventAccessingMissingAttributes();
        Notification::fake();
        $this->actingAs(User::factory()->admin()->create());
    }

    protected function tearDown(): void
    {
        Model::preventAccessingMissingAttributes(false);
        parent::tearDown();
    }

    #[Test]
    public function staff_assign_the_seat_to_the_next_eligible_client(): void
    {
        $session = $this->classSessionAt(1);
        $broke = $this->waiting($session, $this->client(0));
        $next = $this->waiting($session);

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist/assign")->assertOk();

        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $broke->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_BY_ADMIN, $next->refresh()->status);
        $this->assertNotNull($next->booking_session_id);
        $this->assertSame(3, $next->user->activeCreditBooking()->firstOrFail()->remaining_credits);
    }

    #[Test]
    public function staff_assign_the_seat_to_a_chosen_client(): void
    {
        $session = $this->classSessionAt(1);
        $first = $this->waiting($session);
        $chosen = $this->waiting($session);

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist/assign", ['entry_id' => $chosen->id])->assertOk();

        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_BY_ADMIN, $chosen->refresh()->status);
        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $first->refresh()->status);
    }

    #[Test]
    public function assigning_a_held_seat_to_the_offer_holder_fills_its_vacancy(): void
    {
        $session = $this->classSessionAt(1);
        $holder = $this->client();
        $reservation = $this->reserve($session, $holder);
        $entry = $this->waiting($session);
        app(BookingSessionService::class)->cancel($reservation->id, $holder);
        $this->assertSame(WaitlistEntryStatusEnum::OFFERED, $entry->refresh()->status);

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist/assign", ['entry_id' => $entry->id])->assertOk();

        $this->assertSame(WaitlistEntryStatusEnum::BOOKED_BY_ADMIN, $entry->refresh()->status);
        $this->assertSame(WaitlistVacancyFilledViaEnum::ADMIN_ASSIGN, WaitlistVacancy::sole()->filled_via);
    }

    #[Test]
    public function a_full_session_has_no_seat_to_assign(): void
    {
        $session = $this->fullSession();
        $entry = $this->waiting($session);

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist/assign", ['entry_id' => $entry->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'WAITLIST_NO_FREE_SPOT')
            ->assertJsonPath('message', __('waitlist.admin.errors.WAITLIST_NO_FREE_SPOT'));

        $this->assertSame(WaitlistEntryStatusEnum::WAITING, $entry->refresh()->status);
    }

    #[Test]
    public function a_frozen_client_is_refused(): void
    {
        $session = $this->classSessionAt(1);
        $entry = $this->waiting($session);
        $entry->user->update(['status' => UserStatusEnum::FROZEN->value]);

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist/assign", ['entry_id' => $entry->id])
            ->assertForbidden()
            ->assertJsonPath('code', 'FROZEN_USER');
    }

    #[Test]
    public function nobody_eligible_is_explained(): void
    {
        $session = $this->classSessionAt(1);
        $this->waiting($session, $this->client(0));

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist/assign")
            ->assertStatus(422)
            ->assertJsonPath('message', __('waitlist.admin.no_eligible'));
    }

    #[Test]
    public function clients_cannot_assign_seats(): void
    {
        $session = $this->classSessionAt(1);
        $this->waiting($session);
        $this->actingAs($this->client());

        $this->postJson("/admin/operations/schedule/{$session->id}/waitlist/assign")->assertForbidden();
    }
}
