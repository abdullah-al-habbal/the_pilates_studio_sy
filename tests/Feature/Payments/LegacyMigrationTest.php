<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\Booking;
use App\Models\CenterMerchandise;
use App\Models\ClubExpense;
use App\Models\ClubExpenseCategory;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Models\User;
use App\Services\Finance\DailyBalanceService;
use App\Support\Time\StudioTime;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

final class LegacyMigrationTest extends PaymentTestCase
{
    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migration = require base_path('database/migrations/2026_12_09_000300_backfill_payment_ledger_from_legacy.php');
    }

    private function booking(array $attributes): Booking
    {
        return Booking::factory()->create([
            'user_id' => User::factory()->create()->id,
            'package_id' => $this->package->id,
            'status' => 'cancelled',
            ...$attributes,
        ]);
    }

    /**
     * Put the database back into the pre-ledger state: summary columns only, no entries, no origin.
     */
    private function simulatePreLedgerState(): void
    {
        DB::table('payment_entries')->delete();

        foreach (['bookings', 'merchandise_orders', 'refunds', 'club_expenses'] as $table) {
            DB::table($table)->update(['payment_origin' => null]);
        }
    }

    private function seedHistory(): array
    {
        $normal = $this->booking(['paid_amount' => 100, 'currency_id' => $this->usd->id, 'exchange_rate_snapshot' => '1.000000']);
        $noRate = $this->booking(['paid_amount' => 250000, 'currency_id' => $this->syp->id, 'exchange_rate_snapshot' => null]);
        $zeroRate = $this->booking(['paid_amount' => 500, 'currency_id' => $this->syp->id, 'exchange_rate_snapshot' => 0]);
        $unrecorded = $this->booking(['paid_amount' => null, 'currency_id' => null]);
        $free = $this->booking(['paid_amount' => 0, 'currency_id' => $this->usd->id]);

        $item = CenterMerchandise::factory()->create(['stock_quantity' => 50]);
        $order = MerchandiseOrder::factory()->create(['merchandise_id' => $item->id, 'paid_amount' => 40, 'currency_id' => $this->usd->id, 'exchange_rate_snapshot' => '1.000000']);
        $deletedOrder = MerchandiseOrder::factory()->create(['merchandise_id' => $item->id, 'paid_amount' => 60, 'currency_id' => $this->usd->id]);
        $deletedOrder->delete();

        $refund = Refund::factory()->create(['refundable_type' => Booking::class, 'refundable_id' => $normal->id, 'amount' => 20, 'currency_id' => $this->usd->id, 'exchange_rate_snapshot' => '1.000000']);
        $expense = ClubExpense::create([
            'category_id' => ClubExpenseCategory::create(['name' => 'Rent'])->id,
            'amount' => 5000,
            'currency_id' => $this->syp->id,
            'recorded_by' => $this->admin->id,
            'expense_date' => now()->toDateString(),
        ]);

        // BookingObserver fills a missing snapshot on create; history can predate that, so set it raw.
        DB::table('bookings')->where('id', $noRate->id)->update(['exchange_rate_snapshot' => null]);
        DB::table('bookings')->where('id', $zeroRate->id)->update(['exchange_rate_snapshot' => 0]);

        $this->simulatePreLedgerState();

        return compact('normal', 'noRate', 'zeroRate', 'unrecorded', 'free', 'order', 'deletedOrder', 'refund', 'expense');
    }

    #[Test]
    public function every_identifiable_payment_is_preserved_and_missing_rates_are_flagged_not_guessed(): void
    {
        $rows = $this->seedHistory();
        $this->migration->up();

        $entry = fn (string $type, int $id) => PaymentEntry::query()->where('payable_type', $type)->where('payable_id', $id)->first();

        $normal = $entry('booking', $rows['normal']->id);
        $this->assertSame(100, $normal->amount);
        $this->assertSame('1.00000000', $normal->rate_applied);
        $this->assertSame('legacy_snapshot', $normal->rate_source->value);
        $this->assertTrue($normal->is_legacy);
        $this->assertFalse($normal->rate_incomplete);
        $this->assertSame($rows['normal']->purchased_at->toDateTimeString(), $normal->occurred_at->toDateTimeString());

        foreach (['noRate' => 250000, 'zeroRate' => 500] as $key => $amount) {
            $incomplete = $entry('booking', $rows[$key]->id);
            $this->assertNotNull($incomplete, "{$key}: a missing rate must not make a valid payment disappear");
            $this->assertSame($amount, $incomplete->amount);
            $this->assertNull($incomplete->rate_applied, 'no rate is ever invented');
            $this->assertTrue($incomplete->rate_incomplete);
            $this->assertSame('legacy_missing', $incomplete->rate_source->value);
            $this->assertSame($this->syp->id, $incomplete->currency_id);
        }

        $this->assertNull($entry('booking', $rows['unrecorded']->id));
        $this->assertNull($entry('booking', $rows['free']->id));
        $this->assertSame('legacy_unrecorded', $rows['unrecorded']->refresh()->payment_origin);
        $this->assertSame('free', $rows['free']->refresh()->payment_origin);
        $this->assertSame('legacy', $rows['normal']->refresh()->payment_origin);

        $this->assertSame(40, $entry('merchandise_order', $rows['order']->id)->amount);
        $this->assertNull($entry('merchandise_order', $rows['deletedOrder']->id), 'soft-deleted orders are not revenue');

        $refund = $entry('refund', $rows['refund']->id);
        $this->assertSame('out', $refund->direction->value);
        $this->assertSame(20, $refund->amount);

        $expense = $entry('club_expense', $rows['expense']->id);
        $this->assertSame('out', $expense->direction->value);
        $this->assertTrue($expense->rate_incomplete, 'expenses never stored a rate');
    }

    #[Test]
    public function the_migration_is_idempotent_and_never_touches_the_source_columns(): void
    {
        $this->seedHistory();
        $source = fn () => json_decode(json_encode([
            DB::table('bookings')->orderBy('id')->get(['id', 'paid_amount', 'currency_id', 'exchange_rate_snapshot'])->toArray(),
            DB::table('refunds')->orderBy('id')->get(['id', 'amount', 'currency_id', 'exchange_rate_snapshot'])->toArray(),
            DB::table('club_expenses')->orderBy('id')->get(['id', 'amount', 'currency_id'])->toArray(),
        ]), true);
        $before = $source();

        $this->migration->up();
        $count = PaymentEntry::count();
        $this->migration->up();
        $this->migration->up();

        $this->assertSame($count, PaymentEntry::count(), 'a second run creates no duplicates');
        $this->assertSame($before, $source(), 'source columns are untouched');
    }

    #[Test]
    public function the_migration_is_reversible_and_leaves_new_ledger_rows_alone(): void
    {
        $this->seedHistory();
        $this->migration->up();
        $this->assertGreaterThan(0, PaymentEntry::where('is_legacy', true)->count());

        // A purchase made after the migration (not legacy).
        $this->assign([$this->line($this->usd, 150)])->assertCreated();
        $newEntries = PaymentEntry::where('is_legacy', false)->count();

        $this->migration->down();

        $this->assertSame(0, PaymentEntry::where('is_legacy', true)->count());
        $this->assertSame($newEntries, PaymentEntry::where('is_legacy', false)->count());
        $this->assertSame(0, Booking::whereIn('payment_origin', ['legacy', 'legacy_unrecorded'])->count());
    }

    #[Test]
    public function the_integrity_report_reconciles_per_currency_checksums_and_lists_incomplete_rates(): void
    {
        $this->seedHistory();
        $this->migration->up();

        $this->artisan('finance:verify-payments', ['--legacy' => true])
            ->expectsOutputToContain('rate_incomplete')
            ->expectsOutputToContain('incomplete historical exchange-rate data')
            ->assertSuccessful();
    }

    #[Test]
    public function the_report_fails_loudly_when_a_checksum_does_not_reconcile(): void
    {
        $this->seedHistory();
        $this->migration->up();

        DB::table('payment_entries')->where('payable_type', 'booking')->where('currency_code', 'USD')->update(['amount' => 999]);

        $this->artisan('finance:verify-payments', ['--legacy' => true])->assertFailed();
    }

    #[Test]
    public function legacy_payments_are_visible_to_the_ledger_reports(): void
    {
        $this->booking(['paid_amount' => 100, 'currency_id' => $this->usd->id, 'exchange_rate_snapshot' => '1.000000', 'purchased_at' => now()]);
        $this->simulatePreLedgerState();
        $this->migration->up();

        $summary = app(DailyBalanceService::class)->getSummary(StudioTime::now()->toDateString())->keyBy('currencyCode');
        $this->assertSame(100, $summary['USD']->totalRevenue);
    }
}
