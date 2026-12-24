<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Booking;
use App\Models\PaymentEntry;
use PHPUnit\Framework\Attributes\Test;

/**
 * The booking screen must not be a side door around the payment ledger: no revenue-less bookings,
 * no raw money/credit/status edits, no deletes that erase revenue.
 */
final class BookingResourceFinancialGuardTest extends PaymentTestCase
{
    private const URL = '/admin/operations/records/bookings';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin);
    }

    #[Test]
    public function a_booking_created_on_the_screen_has_a_ledger_line(): void
    {
        $this->postJson(self::URL, [
            'user_id' => $this->client->id,
            'package_id' => $this->package->id,
            'payments' => [['currency_id' => $this->usd->id, 'amount' => 150]],
        ])->assertCreated();

        $booking = Booking::query()->firstOrFail();
        $this->assertSame(1, PaymentEntry::query()->where('payable_type', 'booking')->where('payable_id', $booking->id)->count(), 'a revenue-less booking is invisible to reports');
        $this->assertSame('paid', $booking->payment_origin?->value ?? $booking->payment_origin);
    }

    #[Test]
    public function editing_changes_dates_only_and_ignores_tampered_money_credit_and_status(): void
    {
        $this->assign([$this->line($this->usd, 150)])->assertCreated();
        $booking = Booking::query()->firstOrFail();
        $before = $booking->only(['package_id', 'user_id', 'total_credits', 'remaining_credits', 'paid_amount', 'currency_id', 'status']);
        $data = $this->getJson(self::URL . "/{$booking->id}")->assertOk()->json('data');

        $this->postJson(self::URL . "/{$booking->id}", [
            'version' => $data['version'],
            'purchased_at' => $data['values']['purchased_at'],
            'expires_at' => now()->addDays(90)->toDateString(),
            'remaining_credits' => 99,
            'total_credits' => 99,
            'paid_amount' => 1,
            'status' => 'cancelled',
        ])->assertOk();

        $fresh = $booking->fresh();
        $this->assertEquals($before, $fresh->only(array_keys($before)), 'package, price, credits and status are read-only on edit');
        $this->assertSame(now()->addDays(90)->toDateString(), $fresh->expires_at->toDateString());
    }

    #[Test]
    public function the_screen_offers_no_way_to_delete_a_booking(): void
    {
        $this->assign([$this->line($this->usd, 150)])->assertCreated();
        $booking = Booking::query()->firstOrFail();

        $this->assertSame([], $this->getJson(self::URL . "/{$booking->id}")->json('data.actions'));
        $this->assertSame([], $this->getJson(self::URL)->json('meta.bulk'));

        foreach (['delete', 'force_delete'] as $action) {
            $this->postJson(self::URL . "/{$booking->id}/{$action}")->assertStatus(422);
        }

        $this->assertModelExists($booking);
    }
}
