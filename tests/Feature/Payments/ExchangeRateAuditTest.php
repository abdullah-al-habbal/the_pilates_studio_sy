<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Exceptions\FinancialRuleException;
use App\Models\Currency;
use App\Models\ExchangeRateAudit;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\ExchangeRateService;
use PHPUnit\Framework\Attributes\Test;

final class ExchangeRateAuditTest extends PaymentTestCase
{
    private function service(): ExchangeRateService
    {
        return app(ExchangeRateService::class);
    }

    #[Test]
    public function admin_and_main_admin_can_change_a_rate_and_every_change_is_audited(): void
    {
        $this->service()->updateRate($this->syp, '16000', $this->admin, ip: '10.0.0.1');
        $this->service()->updateRate($this->syp->refresh(), '16500', $this->mainAdmin);

        $audits = ExchangeRateAudit::query()->where('currency_id', $this->syp->id)->orderBy('id')->get();
        // [0] = initial creation row from the fixture
        $this->assertCount(3, $audits);

        $this->assertSame($this->admin->id, $audits[1]->changed_by);
        $this->assertSame('15000.00000000', $audits[1]->old_rate);
        $this->assertSame('16000.00000000', $audits[1]->new_rate);
        $this->assertArrayNotHasKey('reason', $audits[1]->getAttributes());
        $this->assertSame('10.0.0.1', $audits[1]->ip);
        $this->assertNotNull($audits[1]->changed_at);

        $this->assertSame($this->mainAdmin->id, $audits[2]->changed_by);
        $this->assertSame('16000.00000000', $audits[2]->old_rate);
        $this->assertSame('16500.00000000', $audits[2]->new_rate);
    }

    #[Test]
    public function a_customer_cannot_change_a_rate(): void
    {
        $this->expectExceptionObject(new FinancialRuleException(FinancialRuleException::RATE_CHANGE_FORBIDDEN, 'You are not allowed to change exchange rates.'));

        $this->service()->updateRate($this->syp, '16000', $this->client);
    }

    #[Test]
    public function no_reason_is_needed_and_the_base_rate_is_fixed(): void
    {
        $this->service()->updateRate($this->syp, '16000', $this->admin);
        $this->assertSame('16000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));

        $this->expectException(FinancialRuleException::class);
        $this->service()->updateRate($this->usd, '2', $this->admin);
    }

    #[Test]
    public function an_outdated_expected_rate_is_a_conflict_and_changes_nothing(): void
    {
        $this->service()->updateRate($this->syp, '16000', $this->admin);
        $audits = ExchangeRateAudit::count();

        try {
            $this->service()->updateRate($this->syp->refresh(), '15500', $this->mainAdmin, expectedRate: '15000');
            $this->fail('conflict expected');
        } catch (FinancialRuleException $e) {
            $this->assertSame(FinancialRuleException::RATE_CONFLICT, $e->errorCode);
            $this->assertSame('16000.00000000', $e->context['current_rate']);
        }

        $this->assertSame('16000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
        $this->assertSame($audits, ExchangeRateAudit::count());

        $this->service()->updateRate($this->syp, '15500', $this->mainAdmin, expectedRate: '16000');
        $this->assertSame('15500.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
    }

    #[Test]
    public function setting_the_same_rate_writes_no_audit(): void
    {
        $audits = ExchangeRateAudit::count();

        $this->service()->updateRate($this->syp, '15000', $this->admin);

        $this->assertSame($audits, ExchangeRateAudit::count());
    }

    #[Test]
    public function a_rate_changed_by_any_other_path_is_still_audited(): void
    {
        $this->syp->update(['exchange_rate' => 17000]);

        $audit = ExchangeRateAudit::query()->where('currency_id', $this->syp->id)->latest('id')->firstOrFail();
        $this->assertNull($audit->changed_by);
        $this->assertSame('15000.00000000', $audit->old_rate);
        $this->assertSame('17000.00000000', $audit->new_rate);
    }

    #[Test]
    public function rate_audits_are_append_only(): void
    {
        $audit = ExchangeRateAudit::firstOrFail();

        $this->expectException(\LogicException::class);
        $audit->update(['new_rate' => '1']);
    }

    #[Test]
    public function sub_one_rates_and_six_decimal_legacy_snapshots_are_stored_exactly(): void
    {
        $this->assertSame('0.30660000', ExactMath::normalizeRate('0.3066'));
        $this->assertSame('13000.12345600', ExactMath::storedRate('13000.123456'));
        $this->assertSame('13000.12345600', Currency::factory()->create(['code' => 'KWD', 'exchange_rate' => 13000.123456])->refresh()->getRawOriginal('exchange_rate'));
    }

    #[Test]
    public function system_rates_accept_at_most_four_decimals_and_must_be_positive(): void
    {
        foreach (['1.23456', '0', '-5', 'abc', '1e3'] as $bad) {
            try {
                ExactMath::normalizeRate($bad);
                $this->fail("{$bad} should be rejected");
            } catch (FinancialRuleException $e) {
                $this->assertSame(FinancialRuleException::RATE_INVALID, $e->errorCode);
            }
        }

        $this->assertSame('15000.50000000', ExactMath::normalizeRate('15000.5'));
    }

    #[Test]
    public function the_rates_endpoint_returns_a_token_that_changes_with_any_rate(): void
    {
        $first = $this->actingAs($this->admin)->getJson('/admin/operations/finance/rates')->assertOk();
        $this->assertTrue($first->json('data.can_override_rates'));
        $this->assertCount(3, $first->json('data.currencies'));

        $this->service()->updateRate($this->syp, '16000', $this->admin);

        $second = $this->actingAs($this->admin)->getJson('/admin/operations/finance/rates')->assertOk();
        $this->assertNotSame($first->json('data.rates_token'), $second->json('data.rates_token'));

        $this->assertTrue($this->actingAs($this->mainAdmin)->getJson('/admin/operations/finance/rates')->json('data.can_override_rates'));
        $this->actingAs($this->client)->getJson('/admin/operations/finance/rates')->assertForbidden();
    }
}
