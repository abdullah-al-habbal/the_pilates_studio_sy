<?php

declare(strict_types=1);

namespace Tests\Feature\Schedule;

use App\Enums\AttendanceStatusEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\Currency;
use App\Models\User;
use App\Services\BookingSession\BookingSessionService;
use App\Support\Time\StudioTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Waitlist\WaitlistFixtures;
use Tests\TestCase;

/** `missed` is also the default of every new seat, so what nobody recorded must never read as an absence. */
final class AttendanceRecordingTest extends TestCase
{
    use RefreshDatabase;
    use WaitlistFixtures;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-15 12:00:00'); // 15:00 in the studio
        Currency::factory()->create(['code' => strtoupper((string) config('currency.base_currency')), 'exchange_rate' => 1, 'is_active' => true]);
        $this->admin = User::factory()->mainAdmin()->create();
        $this->actingAs($this->admin);
    }

    private function mark(ClassSession $session, BookingSession $seat, string $status): int
    {
        return $this->postJson("/admin/operations/schedule/{$session->id}/attendance/{$seat->id}", ['status' => $status])->status();
    }

    /** @return array<int, ?string> attendance shown in the schedule, by seat */
    private function listed(ClassSession $session): array
    {
        return collect($this->getJson("/admin/operations/schedule/{$session->id}")->assertOk()->json('data.seats'))->pluck('attendance', 'id')->all();
    }

    #[Test]
    public function the_schedule_lists_every_reserved_client_and_says_who_is_not_marked(): void
    {
        $session = $this->classSessionAt(8, StudioTime::now()->subHours(2));
        [$came, $absent, $unmarked] = [$this->reserve($session), $this->reserve($session), $this->reserve($session)];

        $this->assertSame(200, $this->mark($session, $came, 'attended'));
        $this->assertSame(200, $this->mark($session, $absent, 'missed'));

        $this->assertEquals([$came->id => 'attended', $absent->id => 'missed', $unmarked->id => null], $this->listed($session));
        $this->assertSame($this->admin->id, $absent->fresh()->attendance_updated_by);
        $this->assertSame([1, 1, 1], [BookingSession::query()->attended()->count(), BookingSession::query()->markedMissed()->count(), BookingSession::query()->unmarked()->count()]);
    }

    #[Test]
    public function attendance_waits_for_the_class(): void
    {
        $tomorrow = $this->classSessionAt(8, StudioTime::now()->addDay());
        $soon = $this->classSessionAt(8, StudioTime::now()->addMinutes(30));
        [$far, $near] = [$this->reserve($tomorrow), $this->reserve($soon)];

        $this->assertSame(422, $this->mark($tomorrow, $far, 'attended'));
        $this->assertSame(422, $this->mark($soon, $near, 'missed'));
        $this->assertSame(200, $this->mark($soon, $near, 'attended'));
    }

    #[Test]
    public function a_walk_in_added_ahead_of_time_has_only_reserved_a_seat(): void
    {
        $ahead = $this->classSessionAt(8, StudioTime::now()->addDays(3));
        $now = $this->classSessionAt(8, StudioTime::now()->subMinutes(10));
        $seats = app(BookingSessionService::class);
        [$early, $here] = [$this->client(), $this->client()];

        $seats->oneTimeAttend($early->id, $ahead->id, $this->admin->id);
        $seats->oneTimeAttend($here->id, $now->id, $this->admin->id);

        $this->assertFalse($early->bookingSessions()->sole()->hasRecordedAttendance());
        $this->assertTrue($here->bookingSessions()->sole()->isAttended());
        $this->assertNotNull($here->bookingSessions()->sole()->attended_at);
    }

    #[Test]
    public function a_client_who_cancelled_can_be_added_again_and_starts_unmarked(): void
    {
        $session = $this->classSessionAt(8, StudioTime::now()->addDays(3));
        $seat = $this->reserve($session);
        $seat->update(['attendance_status' => AttendanceStatusEnum::ATTENDED, 'attendance_updated_by' => $this->admin->id]);
        $seats = app(BookingSessionService::class);
        $seats->cancel($seat->id, $this->admin, true);

        $seats->oneTimeAttend((int) $seat->booking->user_id, $session->id, $this->admin->id);

        $this->assertTrue($seat->fresh()->isReserved());
        $this->assertFalse($seat->fresh()->hasRecordedAttendance());
    }

    #[Test]
    public function a_late_cancellation_is_not_a_no_show(): void
    {
        $session = $this->classSessionAt(8, StudioTime::now()->addHours(5));
        $seat = $this->reserve($session);

        app(BookingSessionService::class)->applyBatch((int) $seat->booking_id, [['booking_session_id' => $seat->id, 'status' => 'late_cancelled']], $this->admin);
        $this->travel(2)->days();

        $this->assertSame(BookingSession::LATE_CANCELLATION, (int) $seat->fresh()->cancellation_type);
        $this->assertSame([0, 0], [BookingSession::query()->markedMissed()->count(), BookingSession::query()->unmarked()->count()]);
    }

    #[Test]
    public function an_expired_package_leaves_no_sessions_to_spend(): void
    {
        $client = $this->client(4);
        $this->assertSame(4, $client->fresh()->total_remaining_credits);

        Booking::query()->where('user_id', $client->id)->update(['expires_at' => now()->subMinute()]);

        $this->assertSame(0, $client->fresh()->total_remaining_credits);
        $this->assertFalse($client->fresh()->can_reserve_class);
    }
}
