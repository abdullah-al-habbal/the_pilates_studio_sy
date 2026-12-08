<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\BookingStatusEnum;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Exceptions\FinancialRuleException;
use App\Handlers\Finance\IssueRefundHandler;
use App\Models\Booking;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;

final class RefundSplitTest extends PaymentTestCase
{
    private function paidBooking(array $payments, int $price = 150, int $remaining = 8, int $credits = 8): Booking
    {
        $package = $this->packageWithBasePrice($price, $credits);
        $client = User::factory()->create();

        $this->assign($payments, package: $package, for: $client)->assertCreated();

        $booking = Booking::query()->where('user_id', $client->id)->firstOrFail();
        $booking->update(['remaining_credits' => $remaining]);

        return $booking->refresh();
    }

    private function refund(Booking $booking, array $body, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->mainAdmin)->postJson("/admin/operations/bookings/{$booking->id}/refund", $body);
    }

    #[Test]
    public function a_usd_payment_can_be_refunded_in_syp(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);
        $before = PaymentEntry::query()->where('payable_type', 'booking')->get()->map->getAttributes()->all();

        $this->refund($booking, [
            'target' => ['kind' => 'whole_base', 'amount' => 40],
            'lines' => [$this->line($this->syp, 600000)],
        ])->assertOk();

        $refund = Refund::query()->firstOrFail();
        $out = PaymentEntry::query()->where('payable_type', 'refund')->where('payable_id', $refund->id)->get();

        $this->assertCount(1, $out);
        $this->assertSame('out', $out[0]->direction->value);
        $this->assertSame('SYP', $out[0]->currency_code);
        $this->assertSame('15000.00000000', $out[0]->rate_applied);
        $this->assertSame($booking->id, $refund->refundable_id);
        $this->assertSame(40, $refund->target_base_amount);
        $this->assertSame(BookingStatusEnum::CANCELLED, $booking->refresh()->status);
        $this->assertSame(
            $before,
            PaymentEntry::query()->where('payable_type', 'booking')->get()->map->getAttributes()->all(),
            'original payment entries are untouched',
        );
    }

    #[Test]
    public function a_refund_can_be_a_multi_currency_combination(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);

        // 20 USD + 255000 SYP (255000 / 15000 = 17 USD) = 37 USD
        $this->refund($booking, [
            'target' => ['kind' => 'whole_base', 'amount' => 37],
            'lines' => [$this->line($this->usd, 20), $this->line($this->syp, 255000)],
        ])->assertOk();

        $this->assertSame(2, PaymentEntry::query()->where('payable_type', 'refund')->count());
        $this->assertNull(Refund::first()->amount, 'multi-line refunds leave the single-currency summary empty');
    }

    #[Test]
    public function a_refund_that_does_not_match_the_target_exactly_is_rejected(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);

        $response = $this->refund($booking, [
            'target' => ['kind' => 'whole_base', 'amount' => 37],
            'lines' => [$this->line($this->usd, 36)],
        ]);

        $response->assertStatus(422)->assertJsonPath('code', 'REFUND_TOTAL_MISMATCH');
        $this->assertSame('1', $response->json('errors.difference'));
        $this->assertSame(0, Refund::count());
        $this->assertSame(BookingStatusEnum::ACTIVE, $booking->refresh()->status);
    }

    #[Test]
    public function a_refund_above_the_remaining_value_is_rejected(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);

        $this->refund($booking, [
            'target' => ['kind' => 'whole_base', 'amount' => 151],
            'lines' => [$this->line($this->usd, 151)],
        ])->assertStatus(422)->assertJsonPath('code', 'REFUND_EXCEEDS_REMAINING');

        $this->assertSame(0, Refund::count());
    }

    #[Test]
    public function the_suggestion_is_proportional_to_unused_sessions_and_informational(): void
    {
        // 8 sessions, 5 consumed, $100 paid => $12.50 per session, 3 unused, exact 37.5, suggestion 37.
        $booking = $this->paidBooking([$this->line($this->usd, 100)], price: 100, remaining: 3, credits: 8);

        $preview = $this->actingAs($this->mainAdmin)->getJson("/admin/operations/bookings/{$booking->id}/refund-preview")->assertOk();

        $this->assertSame(8, $preview->json('data.suggestion.total_sessions'));
        $this->assertSame(5, $preview->json('data.suggestion.consumed_sessions'));
        $this->assertSame(3, $preview->json('data.suggestion.remaining_sessions'));
        $this->assertSame('12.5', $preview->json('data.suggestion.value_per_session'));
        $this->assertSame('37.5', $preview->json('data.suggestion.suggested_exact'));
        $this->assertSame(37, $preview->json('data.suggestion.suggested_base_amount'));
        $this->assertSame('100', $preview->json('data.value_paid'));
    }

    #[Test]
    public function the_admin_may_refund_more_than_the_suggestion_and_both_are_stored(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 100)], price: 100, remaining: 3, credits: 8);

        $this->refund($booking, [
            'target' => ['kind' => 'whole_base', 'amount' => 50],
            'lines' => [$this->line($this->usd, 50)],
        ])->assertOk();

        $refund = Refund::firstOrFail();
        $this->assertSame(50, $refund->target_base_amount);
        $this->assertSame(37, $refund->suggested_base_amount);
        $this->assertSame(3, $refund->suggestion_context['remaining_sessions']);
    }

    #[Test]
    public function a_full_refund_of_a_non_whole_value_loses_nothing(): void
    {
        // Historical payment of 500000 SYP at 15000 is worth 33.333... USD.
        $booking = $this->legacyBooking(500000, '15000.00000000');

        $this->refund($booking, [
            'target' => ['kind' => 'full_remaining'],
            'lines' => [$this->line($this->syp, 500000)],
        ])->assertOk();

        $this->assertSame(BookingStatusEnum::CANCELLED, $booking->refresh()->status);
        $this->assertSame(500000, (int) PaymentEntry::query()->where('payable_type', 'refund')->sum('amount'));
    }

    #[Test]
    public function a_whole_base_refund_is_always_payable_in_base_currency(): void
    {
        $booking = $this->legacyBooking(500000, '15000.00000000');

        // 33 USD <= 33.333... remaining value
        $this->refund($booking, [
            'target' => ['kind' => 'whole_base', 'amount' => 33],
            'lines' => [$this->line($this->usd, 33)],
        ])->assertOk();

        // ...but 34 exceeds it
        $second = $this->legacyBooking(500000, '15000.00000000');
        $this->refund($second, [
            'target' => ['kind' => 'whole_base', 'amount' => 34],
            'lines' => [$this->line($this->usd, 34)],
        ])->assertStatus(422)->assertJsonPath('code', 'REFUND_EXCEEDS_REMAINING');
    }

    #[Test]
    public function a_legacy_payment_without_a_rate_can_only_be_refunded_in_its_own_currency(): void
    {
        $booking = $this->legacyBooking(500000, null);

        $this->refund($booking, ['lines' => [$this->line($this->usd, 10)]])->assertStatus(422);
        $this->refund($booking, ['lines' => [$this->line($this->syp, 500001)]])->assertStatus(422)->assertJsonPath('code', 'REFUND_EXCEEDS_REMAINING');

        $this->refund($booking, ['lines' => [$this->line($this->syp, 200000)]])->assertOk();

        $out = PaymentEntry::query()->where('payable_type', 'refund')->firstOrFail();
        $this->assertNull($out->rate_applied, 'no rate is invented');
        $this->assertTrue($out->rate_incomplete);
        $this->assertSame(PaymentRateSourceEnum::LEGACY_MISSING, $out->rate_source);
    }

    #[Test]
    public function the_old_single_amount_request_still_refunds_in_the_original_currency(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);

        $this->refund($booking, ['amount' => 100])->assertOk();

        $refund = Refund::firstOrFail();
        $this->assertSame(100, $refund->amount);
        $this->assertSame($this->usd->id, $refund->currency_id);
        $this->assertSame(1, PaymentEntry::query()->where('payable_type', 'refund')->count());
    }

    #[Test]
    public function only_the_main_admin_may_refund_or_preview(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);

        $this->refund($booking, ['amount' => 100], $this->admin)->assertForbidden();
        $this->actingAs($this->admin)->getJson("/admin/operations/bookings/{$booking->id}/refund-preview")->assertForbidden();
        $this->refund($booking, ['amount' => 100], $this->client)->assertForbidden();
        $this->assertSame(0, Refund::count());
    }

    #[Test]
    public function the_existing_business_rules_still_apply(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);
        $booking->update(['remaining_credits' => 0, 'status' => BookingStatusEnum::EXHAUSTED]);

        $this->refund($booking, ['amount' => 10])->assertStatus(422);
        $this->assertSame(0, Refund::count());
    }

    #[Test]
    public function a_second_refund_cannot_exceed_the_remaining_value_on_a_merchandise_order(): void
    {
        $order = MerchandiseOrder::factory()->create(['paid_amount' => 100, 'currency_id' => $this->usd->id, 'created_by' => $this->admin->id]);
        $handler = app(IssueRefundHandler::class);

        $handler->handle([
            'user_id' => $order->customer_id, 'refundable_type' => 'merchandise_orders', 'refundable_id' => $order->id,
            'lines' => [$this->line($this->usd, 90)], 'target_kind' => 'whole_base', 'target_amount' => 90,
            'refunded_by' => $this->mainAdmin->id,
        ]);

        try {
            $handler->handle([
                'user_id' => $order->customer_id, 'refundable_type' => 'merchandise_orders', 'refundable_id' => $order->id,
                'lines' => [$this->line($this->usd, 11)], 'target_kind' => 'whole_base', 'target_amount' => 11,
                'refunded_by' => $this->mainAdmin->id,
            ]);
            $this->fail('expected the second refund to be rejected');
        } catch (FinancialRuleException $e) {
            $this->assertSame(FinancialRuleException::REFUND_EXCEEDS_REMAINING, $e->errorCode);
        }

        $this->assertSame(1, Refund::count());

        // exactly the remaining 10 is fine
        $handler->handle([
            'user_id' => $order->customer_id, 'refundable_type' => 'merchandise_orders', 'refundable_id' => $order->id,
            'lines' => [$this->line($this->usd, 10)], 'target_kind' => 'full_remaining',
            'refunded_by' => $this->mainAdmin->id,
        ]);
        $this->assertSame(2, Refund::count());
    }

    #[Test]
    public function a_refund_override_rate_is_audited(): void
    {
        $booking = $this->paidBooking([$this->line($this->usd, 150)]);

        // Pay the 40 USD refund at a negotiated 12000: 480000 SYP.
        $this->refund($booking, [
            'target' => ['kind' => 'whole_base', 'amount' => 40],
            'lines' => [$this->line($this->syp, 480000, ['rate' => '12000', 'rate_reason' => 'Cash desk short of USD'])],
        ])->assertOk();

        $entry = PaymentEntry::query()->where('payable_type', 'refund')->firstOrFail();
        $this->assertSame(PaymentRateSourceEnum::MANUAL_OVERRIDE, $entry->rate_source);
        $this->assertDatabaseHas('rate_override_audits', ['payable_type' => 'refund', 'applied_rate' => '12000.00000000', 'reason' => 'Cash desk short of USD']);
    }

    /**
     * A historical booking as the migration would have produced it (one legacy entry).
     */
    private function legacyBooking(int $amount, ?string $rate): Booking
    {
        $booking = Booking::factory()->create([
            'user_id' => User::factory()->create()->id,
            'package_id' => $this->package->id,
            'total_credits' => 8,
            'remaining_credits' => 4,
            'paid_amount' => $amount,
            'currency_id' => $this->syp->id,
            'status' => BookingStatusEnum::ACTIVE,
            'expires_at' => null,
        ]);

        DB::table('payment_entries')->where('payable_type', 'booking')->where('payable_id', $booking->id)->delete();
        DB::table('payment_entries')->insert([
            'direction' => 'in', 'payable_type' => 'booking', 'payable_id' => $booking->id,
            'currency_id' => $this->syp->id, 'currency_code' => 'SYP', 'decimal_places' => 0,
            'amount' => $amount, 'rate_applied' => $rate,
            'rate_source' => $rate === null ? 'legacy_missing' : 'legacy_snapshot',
            'is_legacy' => 1, 'rate_incomplete' => $rate === null ? 1 : 0,
            'occurred_at' => now(), 'created_at' => now(),
        ]);
        $booking->forceFill(['payment_origin' => 'legacy'])->save();

        return $booking->refresh();
    }
}
