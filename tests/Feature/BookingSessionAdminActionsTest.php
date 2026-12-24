<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\Package;
use App\Models\User;
use App\Services\Booking\BookingFreezeService;
use App\Services\BookingSession\BookingSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Staff screens must never change a booking session without BookingSessionService: raw create/edit
 * used to leave remaining_credits untouched, so credits drifted silently.
 */
final class BookingSessionAdminActionsTest extends TestCase
{
    use RefreshDatabase;

    private static int $slot = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());

    }

    private function booking(int $total = 8, int $remaining = 8, BookingStatusEnum $status = BookingStatusEnum::ACTIVE): Booking
    {
        $package = Package::factory()->create(['total_credits' => $total]);

        return Booking::factory()->create([
            'user_id' => User::factory()->create()->id,
            'package_id' => $package->id,
            'total_credits' => $total,
            'remaining_credits' => $remaining,
            'released_credits' => 0,
            'status' => $status->value,
            'expires_at' => now()->addMonth(),
        ]);
    }

    private function reserved(Booking $booking): BookingSession
    {
        return BookingSession::factory()->create([
            'booking_id' => $booking->id,
            'class_session_id' => ClassSession::factory()->create([
                'date' => now()->addDays(5)->toDateString(),
                // unique (class, date, start_time): the factory picks both at random and could collide
                'start_time' => sprintf('%02d:%02d:00', 6 + intdiv(self::$slot, 60), self::$slot++ % 60),
                'end_time' => '23:59:00',
            ])->id,
        ]);
    }

    private const URL = '/admin/operations/records/booking-sessions';

    private function reserve(Booking $booking, ClassSession $class): TestResponse
    {
        return $this->postJson(self::URL, ['booking_id' => $booking->id, 'class_session_id' => $class->id]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function act(BookingSession $session, string $action, array $data = []): TestResponse
    {
        return $this->postJson(self::URL . "/{$session->id}/{$action}", $data);
    }

    #[Test]
    public function reserving_spends_a_credit(): void
    {
        $booking = $this->booking(8, 8);
        $class = ClassSession::factory()->create(['date' => now()->addDays(3)->toDateString()]);

        $this->reserve($booking, $class)->assertCreated();

        $this->assertSame(7, $booking->refresh()->remaining_credits);
        $this->assertDatabaseHas('booking_sessions', ['booking_id' => $booking->id, 'class_session_id' => $class->id, 'status' => 'reserved']);
    }

    #[Test]
    public function reserving_on_a_frozen_booking_is_refused_and_changes_nothing(): void
    {
        $booking = $this->booking(8, 8, BookingStatusEnum::FROZEN);
        $class = ClassSession::factory()->create(['date' => now()->addDays(3)->toDateString()]);

        $this->reserve($booking, $class)->assertStatus(422);

        $this->assertSame(8, $booking->refresh()->remaining_credits);
        $this->assertDatabaseCount('booking_sessions', 0);
    }

    #[Test]
    public function cancelling_restores_the_credit(): void
    {
        $booking = $this->booking(8, 7);
        $session = $this->reserved($booking);

        $this->act($session, 'cancel', ['reason' => 'test'])->assertOk();

        $this->assertSame(8, $booking->refresh()->remaining_credits);
        $this->assertSame('cancelled', $session->refresh()->status->value);
    }

    #[Test]
    public function swapping_keeps_the_credit_spent_once(): void
    {
        $booking = $this->booking(8, 7);
        $session = $this->reserved($booking);
        $other = ClassSession::factory()->create(['date' => now()->addDays(6)->toDateString()]);

        $this->act($session, 'swap', ['new_class_session_id' => $other->id])->assertOk();

        $this->assertSame(7, $booking->refresh()->remaining_credits);
        $this->assertDatabaseHas('booking_sessions', ['booking_id' => $booking->id, 'class_session_id' => $other->id, 'status' => 'reserved']);
    }

    #[Test]
    public function deleting_and_bulk_deleting_restore_each_credit_once(): void
    {
        $booking = $this->booking(8, 6);
        $a = $this->reserved($booking);
        $b = $this->reserved($booking);

        $this->act($a, 'delete')->assertOk();
        $this->assertSame(7, $booking->refresh()->remaining_credits);

        $this->postJson(self::URL . '/bulk/delete', ['ids' => [$b->id]])->assertOk();
        $this->assertSame(8, $booking->refresh()->remaining_credits);
    }

    #[Test]
    public function a_row_is_never_edited_directly(): void
    {
        $session = $this->reserved($this->booking());

        $this->postJson(self::URL . "/{$session->id}", ['version' => 'x', 'booking_id' => 1])->assertStatus(422);
        $this->assertSame([], $this->getJson(self::URL . "/{$session->id}")->assertOk()->json('data.fields'));
    }

    #[Test]
    public function unfreezing_moves_reserved_sessions_so_cancelling_still_restores_credit(): void
    {
        $booking = $this->booking(8, 6);
        $session = $this->reserved($booking);
        $this->reserved($booking);
        $freeze = app(BookingFreezeService::class);

        $freeze->freeze($booking);
        $resumed = $freeze->unfreeze($booking->refresh());

        $this->assertSame($resumed->id, $session->refresh()->booking_id);
        $this->assertSame(8, $resumed->total_credits);
        $this->assertSame(6, $resumed->remaining_credits);
        $this->assertSame(8, $booking->refresh()->released_credits);

        app(BookingSessionService::class)->cancel($session->id, auth()->user(), true);

        $this->assertSame(7, $resumed->refresh()->remaining_credits, 'credit must come back to the resumed booking');
    }

    #[Test]
    public function a_chain_freeze_keeps_the_invariant(): void
    {
        $booking = $this->booking(8, 6);
        $this->reserved($booking);
        $this->reserved($booking);
        $freeze = app(BookingFreezeService::class);

        $freeze->freeze($booking);
        $second = $freeze->unfreeze($booking->refresh());
        $freeze->freeze($second);
        $third = $freeze->unfreeze($second->refresh());

        $reserved = BookingSession::where('booking_id', $third->id)->where('status', 'reserved')->count();
        $this->assertSame(2, $reserved);
        $this->assertSame($third->total_credits - $third->released_credits - $reserved, $third->remaining_credits);
    }

    #[Test]
    public function unfreeze_refuses_a_booking_that_is_not_frozen(): void
    {
        $booking = $this->booking();

        $this->expectException(ValidationException::class);
        app(BookingFreezeService::class)->unfreeze($booking);
    }

    #[Test]
    public function admins_and_main_admins_may_manage_sessions_but_never_edit_rows_raw(): void
    {
        $session = $this->reserved($this->booking());

        foreach ([User::factory()->admin()->create(), User::factory()->mainAdmin()->create()] as $staff) {
            $this->assertTrue($staff->can('viewAny', BookingSession::class));
            $this->assertTrue($staff->can('create', BookingSession::class));
            $this->assertTrue($staff->can('delete', $session));
            $this->assertTrue($staff->can('deleteAny', BookingSession::class));
            $this->assertTrue($staff->can('swap', $session));
            $this->assertTrue($staff->can('markAttendance', $session));
            $this->assertFalse($staff->can('update', $session), 'raw edits must stay denied');
            $this->assertFalse($staff->can('forceDelete', $session));
        }
    }

    #[Test]
    public function a_customer_cannot_use_the_admin_session_screens_or_actions(): void
    {
        $booking = $this->booking();
        $session = $this->reserved($booking);
        $owner = $booking->user;
        $stranger = User::factory()->create();

        foreach ([$owner, $stranger] as $customer) {
            $this->assertFalse($customer->can('viewAny', BookingSession::class));
            $this->assertFalse($customer->can('create', BookingSession::class));
            $this->assertFalse($customer->can('delete', $session));
            $this->assertFalse($customer->can('deleteAny', BookingSession::class));
            $this->assertFalse($customer->can('swap', $session));
            $this->assertFalse($customer->can('markAttendance', $session));
            $this->assertFalse($customer->can('update', $session));
        }

        // Ownership still lets a client see and cancel their own reservation, and only theirs.
        $this->assertTrue($owner->can('view', $session));
        $this->assertTrue($owner->can('cancel', $session));
        $this->assertFalse($stranger->can('view', $session));
        $this->assertFalse($stranger->can('cancel', $session));

        $this->actingAs($stranger);
        $this->getJson(self::URL)->assertForbidden();
    }

    #[Test]
    public function the_session_list_is_reachable_by_an_admin_without_any_gate_bypass(): void
    {
        $this->booking();
        $this->getJson(self::URL)->assertOk();
    }
}
