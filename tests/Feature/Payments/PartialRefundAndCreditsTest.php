<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\BookingStatusEnum;
use App\Models\Booking;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Models\User;
use App\Support\Finance\IdempotentWrite;
use Illuminate\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\Test;

final class PartialRefundAndCreditsTest extends PaymentTestCase
{
    private function booking(int $remaining = 6): Booking
    {
        $client = User::factory()->create();
        $this->assign([$this->line($this->usd, 150)], for: $client)->assertCreated();

        $booking = Booking::query()->where('user_id', $client->id)->firstOrFail();
        $booking->update(['remaining_credits' => $remaining]);

        return $booking->refresh();
    }

    private function refund(Booking $booking, int $usd, array $extra = [], array $headers = [])
    {
        return $this->actingAs($this->mainAdmin)->postJson("/admin/operations/bookings/{$booking->id}/refund", [
            'target' => ['kind' => 'whole_base', 'amount' => $usd],
            'lines' => [$this->line($this->usd, $usd)],
            ...$extra,
        ], $headers);
    }

    #[Test]
    public function a_partial_refund_can_leave_the_booking_open_and_be_repeated_up_to_the_cap(): void
    {
        $booking = $this->booking();

        $this->refund($booking, 40, ['close_booking' => false])->assertOk();
        $booking->refresh();
        $this->assertSame(BookingStatusEnum::ACTIVE, $booking->status);
        $this->assertSame(6, $booking->remaining_credits);
        $this->assertSame(0, $booking->released_credits);
        $this->assertFalse((bool) Refund::query()->firstOrFail()->closed_booking);

        $this->refund($booking, 60, ['close_booking' => false])->assertOk();
        $this->refund($booking, 51, ['close_booking' => false])->assertStatus(422)
            ->assertJsonPath('code', 'REFUND_EXCEEDS_REMAINING');
        $this->assertSame(2, Refund::query()->count());

        // The last 50 exhausts the refundable value, so the booking closes even without the flag.
        $this->refund($booking, 50, ['close_booking' => false])->assertOk();
        $booking->refresh();
        $this->assertSame(BookingStatusEnum::CANCELLED, $booking->status);
        $this->assertSame(0, $booking->remaining_credits);
        $this->assertSame(6, $booking->released_credits);
    }

    #[Test]
    public function used_credits_counts_consumed_sessions_not_released_ones(): void
    {
        $booking = $this->booking(remaining: 6);
        $this->assertSame(2, $booking->used_credits);

        $this->refund($booking, 30)->assertOk(); // default: close the booking

        $booking->refresh();
        $this->assertSame(BookingStatusEnum::CANCELLED, $booking->status);
        $this->assertSame(2, $booking->used_credits, 'refunded credits are not "used"');
        $this->assertSame(6, $booking->released_credits);
    }

    #[Test]
    public function a_replayed_refund_with_the_same_idempotency_key_is_recorded_once(): void
    {
        $booking = $this->booking();
        $headers = ['Idempotency-Key' => 'refund-key-1'];

        $first = $this->refund($booking, 40, ['close_booking' => false], $headers)->assertOk();
        $second = $this->refund($booking, 40, ['close_booking' => false], $headers)->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Refund::query()->count());
        $this->assertSame(1, PaymentEntry::query()->where('payable_type', 'refund')->count());
    }

    #[Test]
    public function the_idempotent_writer_returns_the_winner_of_a_duplicate_key_race(): void
    {
        $winner = new \stdClass;
        $lookups = 0;

        $result = IdempotentWrite::run(
            'k',
            fn () => throw new UniqueConstraintViolationException('mysql', 'insert', [], new \Exception('dup')),
            function () use (&$lookups, $winner) {
                return ++$lookups === 1 ? null : $winner; // nothing before the write, the winner after the race
            },
        );

        $this->assertSame($winner, $result);
    }

    #[Test]
    public function a_unique_violation_without_an_existing_row_is_not_swallowed(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        IdempotentWrite::run(
            'k',
            fn () => throw new UniqueConstraintViolationException('mysql', 'insert', [], new \Exception('dup')),
            fn () => null,
        );
    }
}
