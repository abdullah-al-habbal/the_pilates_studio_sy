<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Filament\Admin\Pages\Reports;
use App\Models\ClubExpense;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Services\Finance\DailyBalanceService;
use App\Services\Finance\Payments\ExchangeRateService;
use App\Support\Time\StudioTime;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;

/**
 * "Convert to base" in reports uses each ledger line's own rate, exactly, never one float rate per currency.
 */
final class BaseConversionReportTest extends PaymentTestCase
{
    private function summary(): Collection
    {
        $this->actingAs($this->mainAdmin);

        return app(DailyBalanceService::class)->getSummary(StudioTime::now()->toDateString(), null, true)->keyBy('currencyCode');
    }

    #[Test]
    public function a_split_purchase_converts_to_exactly_its_base_price(): void
    {
        $this->assign([$this->line($this->usd, 50), $this->line($this->syp, 1500000)])->assertCreated();

        $summary = $this->summary();

        $this->assertTrue($summary['SYP']->baseConversionApplied);
        $this->assertSame(100, $summary['SYP']->totalRevenueInBase, '1,500,000 SYP at 15,000 = 100 USD');
        $this->assertSame(50, $summary['USD']->totalRevenueInBase);
    }

    #[Test]
    public function a_later_rate_change_does_not_rewrite_earlier_revenue(): void
    {
        $this->assign([$this->line($this->usd, 50), $this->line($this->syp, 1500000)])->assertCreated();

        $this->actingAs($this->admin);
        app(ExchangeRateService::class)->updateRate($this->syp, '20000', $this->admin);

        $this->assertSame(100, $this->summary()['SYP']->totalRevenueInBase, 'the stored line rate (15,000) still applies');
    }

    #[Test]
    public function refunds_and_expenses_reduce_the_converted_balance_at_their_own_rates(): void
    {
        $this->assign([$this->line($this->syp, 2250000)])->assertCreated(); // 150 USD

        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'payments' => [$this->line($this->syp, 300000)],
        ])->assertCreated();
        ClubExpense::query()->update(['status' => 'approved']);

        $summary = $this->summary();

        $this->assertSame(150, $summary['SYP']->totalRevenueInBase);
        $this->assertSame(130, $summary['SYP']->trueBalanceInBase, '150 - 20 (300,000 SYP at 15,000)');
    }

    #[Test]
    public function a_currency_with_a_rate_less_legacy_line_is_not_converted(): void
    {
        $this->assign([$this->line($this->syp, 2250000)])->assertCreated();
        DB::table('payment_entries')->update(['rate_applied' => null, 'rate_incomplete' => true, 'rate_source' => 'legacy_missing']);

        $summary = $this->summary();

        $this->assertFalse($summary['SYP']->baseConversionApplied, 'money without a known rate is never silently dropped from a base total');
        $this->assertNull($summary['SYP']->totalRevenueInBase);
        $this->assertSame(2250000, $summary['SYP']->totalRevenue, 'the per-currency total is still exact');
        $this->assertTrue($summary['SYP']->baseConversionExcluded, 'the report must say this currency is missing from the base totals');
        $this->assertFalse($summary['USD']->baseConversionExcluded);
    }

    #[Test]
    public function the_reports_page_counts_the_studio_day_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 22:30:00', 'UTC'));
        $this->assign([$this->line($this->usd, 50), $this->line($this->syp, 1500000)])->assertCreated();
        Filament::setCurrentPanel('admin');

        $page = Livewire::actingAs($this->mainAdmin)->test(Reports::class)->instance();
        [$start, $end] = $page->getPeriodDates();

        $this->assertSame('2026-12-12', $page->dailyDate);
        $this->assertSame('2026-12-11 21:00:00', $start->copy()->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-12 20:59:59', $end->copy()->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, app(BookingEloquentRepository::class)->getTotalCount($start, $end));
    }

    #[Test]
    public function the_reports_page_tells_the_admin_which_currency_is_missing_from_the_base_totals(): void
    {
        $this->assign([$this->line($this->syp, 2250000)])->assertCreated();
        DB::table('payment_entries')->update(['rate_applied' => null, 'rate_incomplete' => true, 'rate_source' => 'legacy_missing']);

        Filament::setCurrentPanel('admin');

        Livewire::actingAs($this->mainAdmin)
            ->test(Reports::class)
            ->set('convertToBase', true)
            ->assertSee('SYP is not in the')
            ->assertSee('have no recorded exchange rate');
    }

    #[Test]
    public function the_currency_filter_follows_each_tick_and_a_reticked_currency_comes_back(): void
    {
        $this->assign([$this->line($this->usd, 50), $this->line($this->syp, 1500000)])->assertCreated();

        Filament::setCurrentPanel('admin');

        $page = Livewire::actingAs($this->mainAdmin)->test(Reports::class);
        $page->assertSee('SYP — Financial Summary')->assertSee('USD — Financial Summary');

        // Same request as the tick: the report must not lag one click behind.
        $page->set('currencyChecks.SYP', false)
            ->assertSet('selectedCurrencies', fn (array $c): bool => ! in_array('SYP', $c, true) && in_array('USD', $c, true))
            ->assertDontSee('SYP — Financial Summary');

        // `+` on the filtered array used to drop a currency whose index was already taken.
        $page->set('currencyChecks.SYP', true)
            ->assertSet('selectedCurrencies', fn (array $c): bool => in_array('SYP', $c, true) && in_array('USD', $c, true))
            ->assertSee('SYP — Financial Summary');
    }

    #[Test]
    public function the_yearly_report_renders(): void
    {
        Filament::setCurrentPanel('admin');

        Livewire::actingAs($this->mainAdmin)
            ->test(Reports::class)
            ->set('period', 'yearly')
            ->assertSuccessful();
    }
}
