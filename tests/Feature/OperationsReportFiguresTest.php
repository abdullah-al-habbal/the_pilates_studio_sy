<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClubExpenseStatusEnum;
use App\Enums\UserStatusEnum;
use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\ClubExpense;
use App\Models\Currency;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Models\User;
use App\Services\Reports\BusinessReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The figures of Operations → Reports on a fixed set of records. Every expected number is worked out
 * by hand, for the studio day 2026-03-10 (Asia/Damascus, UTC+3).
 */
final class OperationsReportFiguresTest extends TestCase
{
    use RefreshDatabase;

    private const DAY = ['period' => 'daily', 'date' => '2026-03-10'];

    /** First and last second of that studio day, in the UTC the timestamps are stored in. */
    private const FIRST = '2026-03-09 21:00:00';

    private const LAST = '2026-03-10 20:59:59';

    private Currency $usd;

    private Currency $syp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usd = Currency::factory()->create(['code' => config('currency.base_currency'), 'exchange_rate' => 1, 'decimal_places' => 2]);
        $this->syp = Currency::factory()->create(['code' => 'SYP', 'exchange_rate' => 100, 'decimal_places' => 0]);
        $this->actingAs(User::factory()->mainAdmin()->create());
    }

    private function booking(Currency $currency, int $paid, string $at, array $more = []): Booking
    {
        return Booking::factory()->create(['user_id' => User::factory(), 'currency_id' => $currency->id, 'paid_amount' => $paid, 'purchased_at' => $at] + $more);
    }

    private function order(Currency $currency, int $paid, string $at, array $more = []): MerchandiseOrder
    {
        return MerchandiseOrder::factory()->create(['currency_id' => $currency->id, 'paid_amount' => $paid, 'ordered_at' => $at] + $more);
    }

    private function seed_day(): void
    {
        $first = $this->booking($this->usd, 100, self::FIRST);
        $this->booking($this->usd, 200, self::LAST);
        $this->booking($this->usd, 1000, '2026-03-09 20:59:59'); // the second before
        $this->booking($this->usd, 2000, '2026-03-10 21:00:00'); // the second after
        $this->booking($this->usd, 4000, '2026-03-10 09:00:00')->delete();
        $this->booking($this->syp, 250, '2026-03-10 09:00:00');

        $this->order($this->usd, 40, '2026-03-10 09:00:00');
        $this->order($this->syp, 200, '2026-03-10 09:00:00');

        foreach ([[30, ClubExpenseStatusEnum::APPROVED, '2026-03-10'], [500, ClubExpenseStatusEnum::PENDING, '2026-03-10'], [600, ClubExpenseStatusEnum::REJECTED, '2026-03-10'], [700, ClubExpenseStatusEnum::APPROVED, '2026-03-11']] as [$amount, $status, $date]) {
            ClubExpense::factory()->create(['currency_id' => $this->usd->id, 'amount' => $amount, 'status' => $status, 'expense_date' => $date]);
        }

        Refund::factory()->create(['refundable_type' => 'bookings', 'refundable_id' => $first->id, 'currency_id' => $this->usd->id, 'amount' => 60, 'refunded_at' => '2026-03-10 09:00:00']);
        Refund::factory()->create(['refundable_type' => 'bookings', 'refundable_id' => $first->id, 'currency_id' => $this->usd->id, 'amount' => 5, 'refunded_at' => '2026-03-10 21:00:00']);
    }

    /** @return array<string, mixed> */
    private function report(array $input = self::DAY, array $codes = [], bool $convert = false): array
    {
        $reports = app(BusinessReportService::class);

        return $reports->build($reports->range($input), $codes, $convert);
    }

    /** @return array<string, int> */
    private function money(array $report, Currency $currency): array
    {
        $row = $report['summary']->firstWhere('currencyCode', $currency->code);

        return [
            'packages' => $row->packageRevenue, 'store' => $row->merchandiseRevenue, 'revenue' => $row->totalRevenue,
            'expenses' => $row->totalExpenses, 'refunds' => $row->totalRefunds, 'balance' => $row->trueBalance,
        ];
    }

    #[Test]
    public function each_currency_is_added_up_on_its_own_within_the_studio_day(): void
    {
        $this->seed_day();
        $report = $this->report();

        $this->assertSame(['packages' => 300, 'store' => 40, 'revenue' => 340, 'expenses' => 30, 'refunds' => 60, 'balance' => 250], $this->money($report, $this->usd));
        $this->assertSame(['packages' => 250, 'store' => 200, 'revenue' => 450, 'expenses' => 0, 'refunds' => 0, 'balance' => 450], $this->money($report, $this->syp));
        $this->assertFalse($report['converted']);
        $this->assertSame(2, $report['orders']);
    }

    #[Test]
    public function conversion_uses_each_payments_own_rate_and_rounds_once_at_the_end(): void
    {
        $this->seed_day();
        $this->syp->forceFill(['exchange_rate' => 999])->save(); // a later rate changes nothing already recorded

        $row = $this->report(convert: true)['summary']->firstWhere('currencyCode', 'SYP');

        // 250/100 + 200/100 = 4.5, rounded half up once (3 + 2 = 5 if each line were rounded first).
        $this->assertSame(5, $row->totalRevenueInBase);
        $this->assertSame(5, $row->trueBalanceInBase);
        $this->assertFalse($row->baseConversionExcluded);
    }

    #[Test]
    public function a_payment_without_a_rate_keeps_its_currency_out_of_the_converted_figures(): void
    {
        $this->seed_day();
        PaymentEntry::query()->where('currency_id', $this->syp->id)->limit(1)->toBase()->update(['rate_applied' => null, 'rate_incomplete' => true]);

        $row = $this->report(convert: true)['summary']->firstWhere('currencyCode', 'SYP');

        $this->assertTrue($row->baseConversionExcluded);
        $this->assertNull($row->totalRevenueInBase);
        $this->assertSame(450, $row->totalRevenue);
    }

    #[Test]
    public function the_currency_choice_limits_the_money_and_an_empty_period_is_all_zero(): void
    {
        $this->seed_day();

        $this->assertSame(['SYP'], $this->report(codes: ['SYP'])['summary']->pluck('currencyCode')->all());

        $empty = $this->report(['period' => 'daily', 'date' => '2025-01-01']);
        $this->assertSame([0, 0], $empty['summary']->pluck('totalRevenue')->all());
        $this->assertSame([0, 0, [], []], [$empty['bookings'], $empty['orders'], $empty['classes'], $empty['merchandise']]);
    }

    #[Test]
    public function month_year_and_custom_ranges_include_both_of_their_ends(): void
    {
        $this->seed_day();

        foreach ([['period' => 'monthly', 'month' => '2026-03'], ['period' => 'yearly', 'year' => 2026], ['period' => 'custom', 'from' => '2026-03-09', 'to' => '2026-03-11']] as $input) {
            // Everything live: 100 + 200 + 1000 + 2000 (packages) + 40 (store).
            $this->assertSame(3340, $this->money($this->report($input), $this->usd)['revenue'], $input['period']);
        }
    }

    #[Test]
    public function units_sold_are_those_of_the_orders_behind_the_revenue_shown(): void
    {
        $item = CenterMerchandise::factory()->create(['stock_quantity' => 100]);
        $this->order($this->usd, 40, '2026-03-10 09:00:00', ['merchandise_id' => $item->id, 'quantity' => 2]);
        $this->order($this->usd, 90, '2026-02-01 09:00:00', ['merchandise_id' => $item->id, 'quantity' => 5]);
        $this->order($this->usd, 70, '2026-03-10 09:00:00', ['merchandise_id' => $item->id, 'quantity' => 7])->delete();

        $sold = $this->report()['merchandise'];

        $this->assertCount(1, $sold);
        $this->assertSame(2, $sold[0]['quantity']);
        $this->assertStringStartsWith('40', $sold[0]['revenue']);
    }

    #[Test]
    public function a_custom_range_with_one_end_missing_asks_for_both(): void
    {
        foreach (['', '&from=2026-03-01', '&to=2026-03-10'] as $ends) {
            $this->get('/admin/operations/insights/report?period=custom' . $ends)
                ->assertOk()
                ->assertSee(__('dashboard.pages.reports.filters.custom_hint'));
        }

        $this->getJson('/admin/operations/insights/report?period=custom&from=2026-03-10&to=2026-03-01')->assertJsonValidationErrors('to');
    }

    #[Test]
    public function an_admin_who_is_not_the_main_admin_cannot_read_a_report(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/admin/operations/insights/report?period=daily')->assertForbidden();

        $this->actingAs(User::factory()->mainAdmin()->create(['status' => UserStatusEnum::DEACTIVATED]));
        $this->getJson('/admin/operations/insights/report?period=daily')->assertForbidden();
    }
}
