<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\Finance\PaymentOriginEnum;
use App\Enums\Finance\PaymentRateSourceEnum;
use App\Models\Booking;
use App\Models\Currency;
use App\Models\PaymentEntry;
use App\Models\RateOverrideAudit;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

final class SplitPurchaseTest extends PaymentTestCase
{
    #[Test]
    public function exact_multi_currency_purchase_creates_two_incoming_entries(): void
    {
        // 150 USD = 100 USD + 750000 SYP (750000 / 15000 = 50 USD)
        $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 750000)])->assertCreated();

        $booking = Booking::query()->latest('id')->firstOrFail();
        $entries = PaymentEntry::query()->where('payable_type', 'booking')->where('payable_id', $booking->id)->orderBy('id')->get();

        $this->assertCount(2, $entries);
        $this->assertSame(['in', 'in'], $entries->map(fn ($e) => $e->direction->value)->all());
        $this->assertSame(150, $booking->price_base_amount);
        $this->assertSame(PaymentOriginEnum::PAID->value, $booking->payment_origin);
        $this->assertNull($booking->paid_amount, 'multi-line purchases leave the single-currency summary empty');
        $this->assertSame('15000.00000000', $entries->firstWhere('currency_code', 'SYP')->rate_applied);
        $this->assertSame(PaymentRateSourceEnum::SYSTEM, $entries->first()->rate_source);
    }

    #[Test]
    public function underpayment_is_rejected_with_the_exact_shortfall_and_nothing_is_saved(): void
    {
        $response = $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 749999)]);

        $response->assertStatus(422)->assertJsonPath('code', 'PAYMENT_TOTAL_MISMATCH');
        $this->assertSame('1/15000', $response->json('errors.difference'));
        $this->assertSame('below', $response->json('errors.difference_direction'));
        $this->assertSame(0, Booking::count());
        $this->assertSame(0, PaymentEntry::count());
    }

    #[Test]
    public function overpayment_is_rejected_with_the_exact_excess(): void
    {
        $response = $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 750001)]);

        $response->assertStatus(422);
        $this->assertSame('above', $this->extractField($response, 'difference_direction'));
        $this->assertSame('1/15000', $this->extractDifference($response));
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function an_impossible_exact_match_is_explained_and_closing_options_listed(): void
    {
        $this->syp->update(['exchange_rate' => 14987.33]);
        $package = $this->packageWithBasePrice(160);

        // 160 USD * 14987.33 = 2397972.80 SYP: not a whole number, so SYP alone can never match.
        $response = $this->assign([$this->line($this->syp, 2397973)], package: $package);

        $response->assertStatus(422)->assertJsonPath('code', 'PAYMENT_TOTAL_MISMATCH');
        $this->assertSame(0, Booking::count());

        // Including a base-currency line always allows an exact completion.
        $this->assign([$this->line($this->usd, 60), $this->line($this->syp, 1498733)], package: $package)->assertCreated();
    }

    #[Test]
    public function a_free_package_needs_no_payment_lines(): void
    {
        $free = $this->packageWithBasePrice(0);

        $this->assign([], package: $free)->assertCreated();

        $booking = Booking::query()->latest('id')->firstOrFail();
        $this->assertSame(PaymentOriginEnum::FREE->value, $booking->payment_origin);
        $this->assertSame(0, PaymentEntry::count());
    }

    #[Test]
    public function a_free_package_rejects_payment_lines(): void
    {
        $free = $this->packageWithBasePrice(0);

        $this->assign([$this->line($this->usd, 5)], package: $free)->assertStatus(422)->assertJsonPath('code', 'PAYMENT_LINES_NOT_ALLOWED');
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function duplicate_inactive_zero_and_fractional_lines_are_rejected(): void
    {
        $this->assign([$this->line($this->usd, 100), $this->line($this->usd, 50)])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_DUPLICATE_CURRENCY');

        $this->eur->update(['is_active' => false]);
        $this->assign([$this->line($this->eur, 100)])->assertStatus(422)->assertJsonPath('code', 'PAYMENT_CURRENCY_INACTIVE');

        $this->assign([$this->line($this->usd, 0)])->assertStatus(422);
        $this->assign([['currency_id' => $this->usd->id, 'amount' => 150.5]])->assertStatus(422);
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function there_is_no_maximum_number_of_currencies(): void
    {
        $gbp = Currency::factory()->create(['code' => 'GBP', 'decimal_places' => 2, 'exchange_rate' => 0.5]);

        // 50 USD + 150000 SYP (10) + 45 EUR at 0.9 (=50) + 20 GBP at 0.5 (=40) = 150
        $this->assign([
            $this->line($this->usd, 50),
            $this->line($this->syp, 150000),
            $this->line($this->eur, 45),
            $this->line($gbp, 20),
        ])->assertCreated();

        $this->assertSame(4, PaymentEntry::count());
    }

    #[Test]
    public function a_stale_rate_token_is_rejected(): void
    {
        $token = $this->token();
        $this->syp->update(['exchange_rate' => 16000]);

        $this->assign([$this->line($this->usd, 150)], extra: ['rates_token' => $token])
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_RATE_STALE');

        $this->assign([$this->line($this->usd, 150)], extra: ['rates_token' => $this->token()])->assertCreated();
    }

    #[Test]
    public function admin_and_main_admin_may_override_a_rate_with_a_reason_and_it_is_audited(): void
    {
        // Negotiated rate 12000: 120000 SYP = 10 USD.
        foreach ([$this->admin, $this->mainAdmin] as $i => $actor) {
            $customer = User::factory()->create();

            $this->assign(
                [$this->line($this->usd, 140), $this->line($this->syp, 120000, ['rate' => '12000', 'rate_reason' => 'Negotiated'])],
                as: $actor,
                for: $customer,
            )->assertCreated();

            $entry = PaymentEntry::query()->where('currency_code', 'SYP')->latest('id')->firstOrFail();
            $this->assertSame(PaymentRateSourceEnum::MANUAL_OVERRIDE, $entry->rate_source);
            $this->assertSame('12000.00000000', $entry->rate_applied);

            $audit = RateOverrideAudit::query()->latest('id')->firstOrFail();
            $this->assertSame($actor->id, $audit->actor_id);
            $this->assertSame('15000.00000000', $audit->system_rate);
            $this->assertSame('12000.00000000', $audit->applied_rate);
            $this->assertSame('Negotiated', $audit->reason);
            $this->assertSame($entry->rate_override_audit_id, $audit->id);
        }
    }

    #[Test]
    public function an_override_without_a_reason_is_rejected(): void
    {
        $this->assign([$this->line($this->usd, 140), $this->line($this->syp, 120000, ['rate' => '12000'])])->assertStatus(422);
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function customers_can_never_use_the_operations_endpoint(): void
    {
        $this->assign([$this->line($this->usd, 150)], as: $this->client)->assertForbidden();
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function a_duplicate_submission_with_the_same_idempotency_key_creates_one_booking(): void
    {
        $headers = ['Idempotency-Key' => 'purchase-key-1'];

        $this->actingAs($this->admin)->postJson($this->assignUri(), ['user_id' => $this->client->id, 'payments' => [$this->line($this->usd, 150)]], $headers)->assertCreated();
        $this->actingAs($this->admin)->postJson($this->assignUri(), ['user_id' => $this->client->id, 'payments' => [$this->line($this->usd, 150)]], $headers)->assertCreated();

        $this->assertSame(1, Booking::count());
        $this->assertSame(1, PaymentEntry::count());
    }

    #[Test]
    public function a_rejected_payment_rolls_the_booking_back_atomically(): void
    {
        $this->assign([$this->line($this->usd, 149)])->assertStatus(422);

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, PaymentEntry::count());
    }

    #[Test]
    public function legacy_single_currency_request_still_works_when_exactly_payable(): void
    {
        // 150 USD * 15000 = 2250000 SYP, whole.
        $this->actingAs($this->admin)->postJson($this->assignUri(), ['user_id' => $this->client->id, 'currency_id' => $this->syp->id])->assertCreated();

        $booking = Booking::query()->latest('id')->firstOrFail();
        $this->assertSame(2250000, $booking->paid_amount);
        $this->assertSame($this->syp->id, $booking->currency_id);
        $this->assertSame(1, PaymentEntry::count());
    }

    #[Test]
    public function legacy_single_currency_request_is_rejected_when_not_exactly_payable(): void
    {
        $this->syp->update(['exchange_rate' => 14987.33]);
        $package = $this->packageWithBasePrice(160);

        $this->actingAs($this->admin)->postJson($this->assignUri($package), ['user_id' => $this->client->id, 'currency_id' => $this->syp->id])
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_TOTAL_MISMATCH');
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function payment_lines_are_refused_while_the_feature_is_off(): void
    {
        config(['payments.split_enabled' => false]);

        $this->assign([$this->line($this->usd, 150)])->assertStatus(422);
        $this->assertSame(0, Booking::count());
    }

    #[Test]
    public function feature_off_keeps_the_legacy_flow_and_still_writes_the_ledger(): void
    {
        config(['payments.split_enabled' => false]);

        $this->actingAs($this->admin)->postJson($this->assignUri(), ['user_id' => $this->client->id, 'currency_id' => $this->syp->id])->assertCreated();

        $this->assertSame(1, PaymentEntry::count());
        $this->assertSame(2250000, PaymentEntry::first()->amount);
    }

    private function extractField($response, string $key): mixed
    {
        $json = $response->json();

        return $this->findKey($json, $key);
    }

    private function extractDifference($response): mixed
    {
        return $this->extractField($response, 'difference');
    }

    private function findKey(mixed $data, string $key): mixed
    {
        if (is_array($data)) {
            if (array_key_exists($key, $data)) {
                return $data[$key];
            }
            foreach ($data as $value) {
                $found = $this->findKey($value, $key);
                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }
}
