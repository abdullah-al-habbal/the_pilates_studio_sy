<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\DTOs\Finance\PaymentLineDTO;
use App\Exceptions\FinancialRuleException;
use App\Http\Resources\Api\V1\BookingResource;
use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * Contracts the operations UI relies on: rates + token, server-side preview, payment lines in
 * resources, merchandise refund endpoints, rate-audit visibility, typed payment lines.
 */
final class PaymentUiEndpointsTest extends PaymentTestCase
{
    private function preview(array $body, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->postJson('/admin/operations/finance/payments/preview', $body);
    }

    private function packagePreview(array $payments, ?int $packageId = null)
    {
        return $this->preview(['purpose' => 'package', 'package_id' => $packageId ?? $this->package->id, 'payments' => $payments]);
    }

    #[Test]
    public function the_rates_endpoint_reports_token_and_rate_permission(): void
    {
        foreach ([$this->admin, $this->mainAdmin] as $user) {
            $this->actingAs($user)->getJson('/admin/operations/finance/rates')
                ->assertOk()
                ->assertJsonPath('data.can_override_rates', true)
                ->assertJsonPath('data.rates_token', $this->token());
        }
    }

    #[Test]
    public function a_customer_cannot_reach_any_finance_endpoint(): void
    {
        foreach ([['get', '/admin/operations/finance/rates'], ['get', '/admin/operations/finance/rate-audits'], ['post', '/admin/operations/finance/payments/preview']] as [$verb, $uri]) {
            $this->actingAs($this->client)->json($verb, $uri, [])->assertForbidden();
        }
    }

    #[Test]
    public function the_preview_confirms_an_exact_split_and_returns_per_line_base_values(): void
    {
        // 150 USD = 50 USD + 1,500,000 SYP (100 USD)
        $this->packagePreview([$this->line($this->usd, 50), $this->line($this->syp, 1500000)])
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.difference', '0')
            ->assertJsonPath('data.lines.1.base_value', '100');
    }

    #[Test]
    public function the_preview_reports_underpayment_exactly_and_offers_closing_options(): void
    {
        $response = $this->packagePreview([$this->line($this->usd, 100)])->assertOk();

        $response->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.difference', '50')
            ->assertJsonPath('data.difference_direction', 'below');

        $options = collect($response->json('data.closing_options'))->keyBy('code');
        $this->assertSame(50, $options['USD']['amount']);
        $this->assertSame(750000, $options['SYP']['amount']);
        $this->assertSame(45, $options['EUR']['amount']);
    }

    #[Test]
    public function a_mixed_usd_and_syp_payment_is_rechecked_against_each_new_rate(): void
    {
        // $128 package paid with $100 + 420,000 SYP.
        $package = $this->packageWithBasePrice(128);
        $lines = [$this->line($this->usd, 100), $this->line($this->syp, 420000)];

        // 15,000: exactly $28 in SYP.
        $this->packagePreview($lines, $package->id)
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.difference_display', '0')
            ->assertJsonPath('data.target_display', '128')
            ->assertJsonPath('data.total_display', '128')
            ->assertJsonPath('data.lines.1.base_value_display', '28');

        // 14,000: the same SYP is now $30, so $2 over, and nothing can "close" an overpayment.
        $this->syp->update(['exchange_rate' => 14000]);
        $this->packagePreview($lines, $package->id)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.difference_direction', 'above')
            ->assertJsonPath('data.difference_display', '2')
            ->assertJsonPath('data.closing_options', []);
        $this->packagePreview([$this->line($this->usd, 100), $this->line($this->syp, 392000)], $package->id)
            ->assertJsonPath('data.valid', true);

        // 15,500: 420,000 SYP is 840/31 USD. Exact fields keep the fraction; display text never does.
        $this->syp->update(['exchange_rate' => 15500]);
        $response = $this->packagePreview($lines, $package->id)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.difference_direction', 'below')
            ->assertJsonPath('data.difference', '28/31')
            ->assertJsonPath('data.difference_display', '≈ 0.9')
            ->assertJsonPath('data.total_display', '≈ 127.1')
            ->assertJsonPath('data.lines.1.base_value_display', '≈ 27.1');

        $options = collect($response->json('data.closing_options'))->keyBy('code');
        $this->assertSame(14000, $options['SYP']['amount'], '420,000 + 14,000 = 434,000 SYP = $28 at 15,500');
        $this->assertArrayNotHasKey('USD', $options->all(), 'no whole-dollar amount closes 28/31 USD');

        $this->packagePreview([$this->line($this->usd, 100), $this->line($this->syp, 434000)], $package->id)
            ->assertJsonPath('data.valid', true);
    }

    #[Test]
    public function a_tiny_mismatch_is_never_displayed_as_zero(): void
    {
        $package = $this->packageWithBasePrice(128);

        // One SYP too many at 15,000 = 1/15000 USD over.
        $this->packagePreview([$this->line($this->usd, 100), $this->line($this->syp, 420001)], $package->id)
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.difference_direction', 'above')
            ->assertJsonPath('data.difference_display', '< 0.01');
    }

    #[Test]
    public function the_preview_reports_overpayment(): void
    {
        $this->packagePreview([$this->line($this->usd, 151)])
            ->assertJsonPath('data.valid', false)
            ->assertJsonPath('data.difference', '1')
            ->assertJsonPath('data.difference_direction', 'above');
    }

    #[Test]
    public function a_free_package_previews_as_valid_without_lines(): void
    {
        $free = $this->packageWithBasePrice(0);

        $this->packagePreview([], $free->id)->assertOk()->assertJsonPath('data.valid', true);
    }

    #[Test]
    public function the_preview_rejects_an_inactive_currency_and_a_per_line_rate(): void
    {
        $this->syp->update(['is_active' => false]);
        $this->packagePreview([$this->line($this->syp, 1500000)])
            ->assertOk()->assertJsonPath('data.valid', false)->assertJsonPath('data.code', FinancialRuleException::CURRENCY_INACTIVE);

        $this->syp->update(['is_active' => true]);
        $this->packagePreview([$this->line($this->syp, 1500000, ['rate' => '16000'])])
            ->assertOk()->assertJsonPath('data.valid', false)->assertJsonPath('data.code', FinancialRuleException::RATE_CHANGE_FORBIDDEN);
    }

    #[Test]
    public function the_preview_never_writes_anything(): void
    {
        $this->packagePreview([$this->line($this->usd, 150)])->assertOk();

        $this->assertSame(0, Booking::count());
        $this->assertSame(0, PaymentEntry::count());
    }

    #[Test]
    public function an_expense_preview_totals_the_lines_without_a_target(): void
    {
        $this->preview(['purpose' => 'expense', 'payments' => [$this->line($this->usd, 50), $this->line($this->syp, 150000)]])
            ->assertOk()->assertJsonPath('data.valid', true)->assertJsonPath('data.total', '60');
    }

    #[Test]
    public function a_refund_preview_is_main_admin_only(): void
    {
        $order = $this->paidOrder();

        $body = ['purpose' => 'refund_merchandise', 'refundable_id' => $order->id, 'target_kind' => 'full_remaining', 'payments' => [$this->line($this->usd, 200)]];

        $this->preview($body, $this->admin)->assertOk()->assertJsonPath('data.valid', false);
        $this->preview($body, $this->mainAdmin)->assertOk()->assertJsonPath('data.valid', true);
    }

    #[Test]
    public function rate_audits_are_visible_to_admins_only(): void
    {
        $this->actingAs($this->admin)->getJson('/admin/operations/finance/rate-audits')->assertOk()->assertJsonStructure(['data' => ['rate_changes', 'overrides']]);
        $this->actingAs($this->client)->getJson('/admin/operations/finance/rate-audits')->assertForbidden();
    }

    #[Test]
    public function client_details_expose_payment_lines_and_refundability_for_split_bookings(): void
    {
        $this->assign([$this->line($this->usd, 50), $this->line($this->syp, 1500000)])->assertCreated();

        $data = $this->actingAs($this->admin)->getJson("/admin/operations/clients/{$this->client->id}/details")->assertOk()->json('data');

        $package = $data['active_package'];
        $this->assertNull($package['paid_amount'], 'split payments leave the legacy summary empty');
        $this->assertTrue($package['has_recorded_payment']);
        $this->assertSame(150, $package['price_base_amount']);
        $this->assertEqualsCanonicalizing(['USD', 'SYP'], array_column($package['payments'], 'currency_code'));
        $this->assertSame('15000.00000000', collect($package['payments'])->firstWhere('currency_code', 'SYP')['rate']);
        $this->assertArrayNotHasKey('reason', $package['payments'][0], 'override audit internals are not exposed here');
    }

    #[Test]
    public function client_details_expose_store_order_ids_and_lines(): void
    {
        $order = $this->paidOrder();

        $purchase = $this->actingAs($this->admin)->getJson("/admin/operations/clients/{$this->client->id}/details")->json('data.store_purchases.0');

        $this->assertSame($order->id, $purchase['id']);
        $this->assertCount(2, $purchase['payments']);
    }

    #[Test]
    public function the_customer_api_booking_resource_exposes_the_customers_own_payment_lines(): void
    {
        $this->assign([$this->line($this->usd, 150)])->assertCreated();
        $booking = Booking::firstOrFail();

        $payload = (new BookingResource($booking))->resolve();

        $this->assertSame('USD', $payload['payments'][0]['currency_code']);
        $this->assertSame(150, $payload['payments'][0]['amount']);
        $this->assertArrayNotHasKey('rate_override_audit_id', $payload['payments'][0]);
    }

    // ------------------------------------------------------------ merchandise refunds

    private function paidOrder(): MerchandiseOrder
    {
        $item = CenterMerchandise::factory()->create(['stock_quantity' => 10]);
        $item->prices()->create(['currency_id' => $this->usd->id, 'amount' => 100]);

        $this->actingAs($this->admin)->postJson('/admin/operations/store/orders', [
            'customer_id' => $this->client->id,
            'merchandise_id' => $item->id,
            'quantity' => 2,
            'payments' => [$this->line($this->usd, 100), $this->line($this->syp, 1500000)],
        ])->assertCreated();

        return MerchandiseOrder::query()->latest('id')->firstOrFail();
    }

    #[Test]
    public function the_merchandise_refund_preview_shows_value_paid_and_original_rates(): void
    {
        $order = $this->paidOrder();

        $this->actingAs($this->mainAdmin)->getJson("/admin/operations/store/orders/{$order->id}/refund-preview")
            ->assertOk()
            ->assertJsonPath('data.mode', 'value')
            ->assertJsonPath('data.value_paid', '200')
            ->assertJsonPath('data.remaining_refundable', '200')
            ->assertJsonPath('data.original_rates.' . $this->syp->id, '15000.00000000');

        $this->actingAs($this->admin)->getJson("/admin/operations/store/orders/{$order->id}/refund-preview")->assertForbidden();
    }

    #[Test]
    public function a_merchandise_order_can_be_partially_refunded_in_another_currency_then_the_rest(): void
    {
        $order = $this->paidOrder();
        $uri = "/admin/operations/store/orders/{$order->id}/refund";

        // 50 USD refunded as EUR (rate 0.9 => 45 EUR)
        $this->actingAs($this->mainAdmin)->postJson($uri, [
            'target' => ['kind' => 'whole_base', 'amount' => 50],
            'lines' => [$this->line($this->eur, 45)],
        ])->assertOk();

        $this->assertSame(1, Refund::count());

        // above the remaining 150 is rejected, the exact rest is accepted
        $this->actingAs($this->mainAdmin)->postJson($uri, [
            'target' => ['kind' => 'whole_base', 'amount' => 151],
            'lines' => [$this->line($this->usd, 151)],
        ])->assertStatus(422)->assertJsonPath('code', FinancialRuleException::REFUND_EXCEEDS_REMAINING);

        $this->actingAs($this->mainAdmin)->postJson($uri, [
            'target' => ['kind' => 'full_remaining'],
            'lines' => [$this->line($this->usd, 150)],
        ])->assertOk();

        $this->assertSame(2, Refund::count());
    }

    #[Test]
    public function a_merchandise_refund_is_main_admin_only(): void
    {
        $order = $this->paidOrder();
        $uri = "/admin/operations/store/orders/{$order->id}/refund";
        $body = ['target' => ['kind' => 'full_remaining'], 'lines' => [$this->line($this->usd, 200)]];

        $this->actingAs($this->admin)->postJson($uri, $body)->assertForbidden();
        $this->assertSame(0, Refund::count());
    }

    // ------------------------------------------------------------ typed lines

    #[Test]
    public function raw_input_becomes_typed_lines_or_a_precise_error(): void
    {
        $lines = PaymentLineDTO::listFrom([['currency_id' => '3', 'amount' => '250']]);

        $this->assertSame(3, $lines[0]->currencyId);
        $this->assertSame(250, $lines[0]->amount);
        $this->assertSame(150, PaymentLineDTO::fromArray(['currency_id' => 1, 'amount' => 150.0])->amount, 'integral floats from form libraries are whole numbers');
        $this->assertNull(PaymentLineDTO::listFrom(null));
        $this->assertSame([], PaymentLineDTO::listFrom([]));
        $this->assertSame(5, PaymentLineDTO::fromArray(['currency_id' => 1, 'amount' => 5, 'rate' => ''])->amount, 'a blank rate is no rate');

        try {
            PaymentLineDTO::fromArray(['currency_id' => 3, 'amount' => 250, 'rate' => '15000.5']);
            $this->fail('a per-line rate must be refused');
        } catch (FinancialRuleException $e) {
            $this->assertSame(FinancialRuleException::RATE_CHANGE_FORBIDDEN, $e->errorCode);
        }

        foreach ([['currency_id' => 1, 'amount' => '1.5'], ['currency_id' => 1, 'amount' => 1.5], ['amount' => 5], 'x'] as $bad) {
            try {
                PaymentLineDTO::fromArray($bad);
                $this->fail('expected a FinancialRuleException');
            } catch (FinancialRuleException $e) {
                $this->assertSame(FinancialRuleException::AMOUNT_INVALID, $e->errorCode);
            }
        }
    }
}
