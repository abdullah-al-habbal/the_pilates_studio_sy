<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Exceptions\FinancialRuleException;
use App\Models\ExchangeRateAudit;
use App\Models\PaymentEntry;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The operations quick rate modal: PUT finance/rates/{currency} and GET finance/rates/history.
 */
final class QuickRateUpdateTest extends PaymentTestCase
{
    private function uri(int $currencyId): string
    {
        return "/admin/operations/finance/rates/{$currencyId}";
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function privilegedRoles(): array
    {
        return ['admin' => ['admin'], 'main admin' => ['mainAdmin']];
    }

    #[Test]
    #[DataProvider('privilegedRoles')]
    public function admin_and_main_admin_update_the_rate_app_wide_without_a_reason(string $who): void
    {
        $before = $this->token();

        $response = $this->actingAs($this->{$who})
            ->putJson($this->uri($this->syp->id), ['rate' => '15500', 'expected_rate' => '15000'])
            ->assertOk()
            ->assertJsonPath('data.updated.rate', '15500.00000000')
            ->assertJsonPath('data.can_override_rates', true);

        $this->assertSame('15500.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
        $this->assertNotSame($before, $response->json('data.rates_token'));
        $this->assertSame($this->token(), $response->json('data.rates_token'));

        $syp = collect($response->json('data.currencies'))->firstWhere('code', 'SYP');
        $this->assertSame('15500.00000000', $syp['rate']);

        $latest = $response->json('data.recent_changes.0');
        $this->assertSame('SYP', $latest['currency_code']);
        $this->assertSame('15000.00000000', $latest['old_rate']);
        $this->assertSame('15500.00000000', $latest['new_rate']);
        $this->assertSame($this->{$who}->fullname, $latest['changed_by']);

        $audit = ExchangeRateAudit::query()->latest('id')->firstOrFail();
        $this->assertSame($this->{$who}->id, $audit->changed_by);
    }

    #[Test]
    public function an_open_form_with_the_old_token_is_then_rejected_as_stale(): void
    {
        $oldToken = $this->token();

        $this->actingAs($this->admin)->putJson($this->uri($this->syp->id), ['rate' => '15500'])->assertOk();

        $this->assign([$this->line($this->usd, 150)], extra: ['rates_token' => $oldToken])
            ->assertStatus(422)
            ->assertJsonPath('code', FinancialRuleException::RATE_STALE);
    }

    #[Test]
    public function an_outdated_expected_rate_returns_409_and_changes_nothing(): void
    {
        $this->actingAs($this->mainAdmin)->putJson($this->uri($this->syp->id), ['rate' => '16000'])->assertOk();
        $audits = ExchangeRateAudit::count();

        $this->actingAs($this->admin)
            ->putJson($this->uri($this->syp->id), ['rate' => '15500', 'expected_rate' => '15000'])
            ->assertStatus(409)
            ->assertJsonPath('code', FinancialRuleException::RATE_CONFLICT);

        $this->assertSame('16000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
        $this->assertSame($audits, ExchangeRateAudit::count());
    }

    #[Test]
    public function the_base_currency_and_invalid_rates_are_refused(): void
    {
        $this->actingAs($this->admin)->putJson($this->uri($this->usd->id), ['rate' => '2'])
            ->assertStatus(422)->assertJsonPath('code', FinancialRuleException::RATE_INVALID);

        foreach (['0', '15000.12345'] as $bad) {
            $this->actingAs($this->admin)->putJson($this->uri($this->syp->id), ['rate' => $bad])
                ->assertStatus(422)->assertJsonPath('code', FinancialRuleException::RATE_INVALID);
        }

        foreach (['-5', 'abc', '1e3', ''] as $bad) {
            $this->actingAs($this->admin)->putJson($this->uri($this->syp->id), ['rate' => $bad])->assertStatus(422);
        }

        $this->syp->update(['is_active' => false]);
        $this->actingAs($this->admin)->putJson($this->uri($this->syp->id), ['rate' => '15500'])
            ->assertStatus(422)->assertJsonPath('code', FinancialRuleException::CURRENCY_INACTIVE);

        $this->assertSame('15000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
    }

    #[Test]
    public function customers_and_guests_cannot_update_or_read_rates(): void
    {
        $this->actingAs($this->client)->putJson($this->uri($this->syp->id), ['rate' => '15500'])->assertForbidden();
        $this->actingAs($this->client)->getJson('/admin/operations/finance/rates/history')->assertForbidden();

        auth()->logout();
        $this->putJson($this->uri($this->syp->id), ['rate' => '15500'])->assertUnauthorized();

        $this->assertSame('15000.00000000', $this->syp->refresh()->getRawOriginal('exchange_rate'));
    }

    #[Test]
    public function history_lists_recent_changes_newest_first(): void
    {
        $this->actingAs($this->admin)->putJson($this->uri($this->syp->id), ['rate' => '15500'])->assertOk();
        $this->actingAs($this->admin)->putJson($this->uri($this->syp->id), ['rate' => '15700'])->assertOk();

        $changes = $this->actingAs($this->mainAdmin)->getJson('/admin/operations/finance/rates/history')
            ->assertOk()->json('data.recent_changes');

        $this->assertLessThanOrEqual(10, count($changes));
        $this->assertSame('15500.00000000', $changes[0]['old_rate']);
        $this->assertSame('15700.00000000', $changes[0]['new_rate']);
        $this->assertSame('15000.00000000', $changes[1]['old_rate']);
        $this->assertArrayNotHasKey('reason', $changes[0]);
    }

    #[Test]
    #[DataProvider('privilegedRoles')]
    public function the_sidebar_offers_the_rate_modal_as_an_action_not_a_tab(string $who): void
    {
        $html = $this->actingAs($this->{$who})->get('/admin/operations')->assertOk()->getContent();

        $this->assertStringContainsString('data-action="update-rates"', $html);
        $this->assertStringNotContainsString('data-tab="update-rates"', $html);
        $this->assertStringContainsString(__('dashboard.operations_ui.sidebar.currency_rates'), $html);
    }

    #[Test]
    public function recorded_payments_keep_their_rate_after_an_update(): void
    {
        $this->assign([$this->line($this->usd, 140), $this->line($this->syp, 150000)])->assertCreated();

        $this->actingAs($this->admin)->putJson($this->uri($this->syp->id), ['rate' => '15500'])->assertOk();

        $entry = PaymentEntry::query()->where('currency_code', 'SYP')->firstOrFail();
        $this->assertSame('15000.00000000', $entry->rate_applied);

        // The next payment converts at the new rate: 155000 SYP = 10 USD.
        $this->assign([$this->line($this->usd, 140), $this->line($this->syp, 155000)], for: User::factory()->create())->assertCreated();
    }
}
