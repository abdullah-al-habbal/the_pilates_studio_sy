<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Enums\ClubExpenseStatusEnum;
use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\ClubExpense;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Repositories\Eloquent\ClubExpense\ClubExpenseEloquentRepository;
use App\Services\Finance\DailyBalanceService;
use App\Support\Time\StudioTime;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;

final class MerchandiseAndExpenseSplitTest extends PaymentTestCase
{
    private CenterMerchandise $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->item = CenterMerchandise::factory()->create(['stock_quantity' => 10]);
        $this->item->prices()->create(['currency_id' => $this->usd->id, 'amount' => 100]);
    }

    private function order(array $payments, int $quantity = 2): TestResponse
    {
        return $this->actingAs($this->admin)->postJson('/admin/operations/store/orders', [
            'customer_id' => $this->client->id,
            'merchandise_id' => $this->item->id,
            'quantity' => $quantity,
            'payments' => $payments,
        ]);
    }

    #[Test]
    public function a_merchandise_order_can_be_paid_in_several_currencies_exactly(): void
    {
        // 2 x 100 = 200 USD = 100 USD + 1500000 SYP (100 USD)
        $this->order([$this->line($this->usd, 100), $this->line($this->syp, 1500000)])->assertCreated();

        $order = MerchandiseOrder::firstOrFail();
        $this->assertSame(200, $order->price_base_amount);
        $this->assertSame(2, PaymentEntry::query()->where('payable_type', 'merchandise_order')->where('payable_id', $order->id)->count());
        $this->assertSame(8, $this->item->refresh()->stock_quantity);
    }

    #[Test]
    public function a_merchandise_mismatch_rolls_back_the_order_and_the_stock(): void
    {
        $this->order([$this->line($this->usd, 100), $this->line($this->syp, 1499999)])
            ->assertStatus(422)->assertJsonPath('code', 'PAYMENT_TOTAL_MISMATCH');

        $this->assertSame(0, MerchandiseOrder::count());
        $this->assertSame(0, PaymentEntry::count());
        $this->assertSame(10, $this->item->refresh()->stock_quantity);
    }

    #[Test]
    public function an_expense_can_be_paid_in_two_currencies(): void
    {
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent',
            'payments' => [$this->line($this->usd, 50), $this->line($this->syp, 200000)],
        ])->assertCreated();

        $expense = ClubExpense::firstOrFail();
        $this->assertSame(ClubExpenseStatusEnum::PENDING, $expense->status);
        $entries = PaymentEntry::query()->where('payable_type', 'club_expense')->get();
        $this->assertCount(2, $entries);
        $this->assertSame(['out', 'out'], $entries->map(fn ($e) => $e->direction->value)->all());
        $this->assertNull($expense->amount, 'multi-line expenses leave the single-currency summary empty');
    }

    #[Test]
    public function the_approvals_list_shows_a_split_expense_with_its_ledger_lines(): void
    {
        // A split expense has no currency_id / amount on the row: the list used to read
        // $expense->currency->code and failed with "Attempt to read property "code" on null".
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent',
            'payments' => [$this->line($this->usd, 5), $this->line($this->syp, 26000)],
        ])->assertCreated();
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Water', 'currency_id' => $this->syp->id, 'amount' => 30000,
        ])->assertCreated();

        $rows = collect($this->actingAs($this->mainAdmin)->getJson('/admin/operations/approvals/pending')
            ->assertOk()->json('data'))->keyBy('category_name');

        $split = $rows['Rent'];
        $this->assertNull($split['currency_code']);
        $this->assertSame(
            [['USD', 5, 2], ['SYP', 26000, 0]],
            array_map(fn (array $l): array => [$l['currency_code'], $l['amount'], $l['decimal_places']], $split['payments']),
        );

        $single = $rows['Water'];
        $this->assertSame('SYP', $single['currency_code']);
        $this->assertSame(30000, $single['amount']);
        $this->assertSame([['SYP', 30000]], array_map(fn (array $l): array => [$l['currency_code'], $l['amount']], $single['payments']));
    }

    #[Test]
    public function a_single_currency_expense_request_still_works_and_needs_no_base_total(): void
    {
        // 500000 SYP is not a whole USD amount: expenses have no base target, so it must be accepted.
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'currency_id' => $this->syp->id, 'amount' => 500000,
        ])->assertCreated();

        $expense = ClubExpense::firstOrFail();
        $this->assertSame(500000, $expense->amount);
        $this->assertSame($this->syp->id, $expense->currency_id);
        $this->assertSame('15000.00000000', $expense->exchange_rate_snapshot);
        $this->assertSame(1, PaymentEntry::count());
    }

    #[Test]
    public function pending_and_rejected_expenses_never_count_and_approved_ones_do(): void
    {
        $repo = app(ClubExpenseEloquentRepository::class);
        $payments = [$this->line($this->usd, 50), $this->line($this->syp, 200000)];

        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', ['category_name' => 'A', 'payments' => $payments])->assertCreated();
        $this->actingAs($this->admin)->postJson('/admin/operations/finance/expenses', ['category_name' => 'B', 'payments' => $payments])->assertCreated();
        [$first, $second] = ClubExpense::orderBy('id')->get();

        $this->assertCount(0, $repo->getTotalsByCurrency(), 'pending expenses are excluded');

        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/approvals/{$first->id}/approve")->assertOk();
        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/approvals/{$second->id}/reject", ['expense' => $second->id, 'rejection_reason' => 'duplicate'])->assertOk();

        $totals = $repo->getTotalsByCurrency();
        $this->assertSame(50, (int) $totals[$this->usd->id]->total);
        $this->assertSame(200000, (int) $totals[$this->syp->id]->total);
        $this->assertSame(4, PaymentEntry::where('payable_type', 'club_expense')->count(), 'rejected entries stay (append-only) but do not count');
    }

    #[Test]
    public function a_main_admin_expense_is_auto_approved_and_counted(): void
    {
        $this->actingAs($this->mainAdmin)->postJson('/admin/operations/finance/expenses', [
            'category_name' => 'Rent', 'payments' => [$this->line($this->usd, 20)],
        ])->assertCreated();

        $this->assertSame(20, (int) app(ClubExpenseEloquentRepository::class)->getTotalsByCurrency()[$this->usd->id]->total);
    }

    #[Test]
    public function the_daily_balance_follows_the_studio_day_after_midnight(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 22:30:00', 'UTC'));
        $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 750000)])->assertCreated();
        $this->actingAs($this->mainAdmin)->postJson('/admin/operations/finance/expenses', ['category_name' => 'X', 'payments' => [$this->line($this->usd, 10)]])->assertCreated();

        $today = app(DailyBalanceService::class)->getSummary()->keyBy('currencyCode');
        $studioDay = app(DailyBalanceService::class)->getSummary('2026-12-12')->keyBy('currencyCode');
        $dayBefore = app(DailyBalanceService::class)->getSummary('2026-12-11')->keyBy('currencyCode');

        $this->assertSame(100, $today['USD']->totalRevenue);
        $this->assertSame(10, $today['USD']->totalExpenses);
        $this->assertSame(100, $studioDay['USD']->totalRevenue);
        $this->assertSame(0, $dayBefore['USD']->totalRevenue);
        $this->assertSame(0, $dayBefore['USD']->totalExpenses);
    }

    #[Test]
    public function the_daily_balance_reads_the_ledger_in_both_directions_per_currency(): void
    {
        // in: 150 USD purchase paid 100 USD + 750000 SYP
        $this->assign([$this->line($this->usd, 100), $this->line($this->syp, 750000)])->assertCreated();
        // out: approved expense 10 USD, refund of 20 USD
        $this->actingAs($this->mainAdmin)->postJson('/admin/operations/finance/expenses', ['category_name' => 'X', 'payments' => [$this->line($this->usd, 10)]])->assertCreated();
        $booking = Booking::firstOrFail();
        $this->actingAs($this->mainAdmin)->postJson("/admin/operations/bookings/{$booking->id}/refund", [
            'target' => ['kind' => 'whole_base', 'amount' => 20], 'lines' => [$this->line($this->usd, 20)],
        ])->assertOk();

        $summary = app(DailyBalanceService::class)->getSummary(StudioTime::now()->toDateString())->keyBy('currencyCode');

        $this->assertSame(100, $summary['USD']->totalRevenue);
        $this->assertSame(10, $summary['USD']->totalExpenses);
        $this->assertSame(20, $summary['USD']->totalRefunds);
        $this->assertSame(70, $summary['USD']->trueBalance);
        $this->assertSame(750000, $summary['SYP']->totalRevenue);
        $this->assertSame(750000, $summary['SYP']->trueBalance);
    }
}
