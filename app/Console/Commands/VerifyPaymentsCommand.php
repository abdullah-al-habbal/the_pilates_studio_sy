<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingStatusEnum;
use App\Enums\Finance\PaymentOriginEnum;
use App\Models\Booking;
use App\Models\ClubExpense;
use App\Models\MerchandiseOrder;
use App\Models\PaymentEntry;
use App\Models\Refund;
use App\Services\Finance\Payments\ExactMath;
use App\Services\Finance\Payments\RefundPaymentService;
use Brick\Math\BigRational;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

#[Signature('finance:verify-payments {--legacy : Also print the legacy migration integrity report}')]
#[Description('Verify the payment ledger: exact purchase totals, refund caps, free rows, legacy migration integrity')]
final class VerifyPaymentsCommand extends Command
{
    /** @var list<string> */
    private array $violations = [];

    public function handle(): int
    {
        // Freeze-chain links (any with a parent) carry a copy of the root's payment summary; the ledger lines live on the root.
        $this->verifyPurchases(Booking::query()->whereNull('parent_booking_id'), PaymentEntry::TYPE_BOOKING, 'booking');
        $this->verifyPurchases(MerchandiseOrder::query(), PaymentEntry::TYPE_MERCHANDISE_ORDER, 'merchandise order');
        $this->verifyUnrecordedPurchases(Booking::query()->whereNull('parent_booking_id'), PaymentEntry::TYPE_BOOKING, 'booking');
        $this->verifyUnrecordedPurchases(MerchandiseOrder::query(), PaymentEntry::TYPE_MERCHANDISE_ORDER, 'merchandise order');
        $this->verifyRefundCaps(Booking::query(), 'booking');
        $this->verifyRefundCaps(MerchandiseOrder::query(), 'merchandise order');
        $this->verifyPendingPurchases();
        $this->verifyExpenses();
        $this->verifyEntryShape();

        if ($this->option('legacy')) {
            $this->legacyReport();
        }

        if ($this->violations === []) {
            $this->info('Ledger verified: no violations.');

            return self::SUCCESS;
        }

        $this->error(count($this->violations) . ' violation(s):');
        foreach (array_slice($this->violations, 0, 200) as $violation) {
            $this->line(' - ' . $violation);
        }

        return self::FAILURE;
    }

    /**
     * New (non-legacy) purchases: lines must be worth exactly the stored base price; free rows have no lines.
     *
     * @param  Builder<Model>  $query
     */
    private function verifyPurchases($query, string $type, string $label): void
    {
        $query->whereIn('payment_origin', [PaymentOriginEnum::PAID->value, PaymentOriginEnum::FREE->value])
            ->chunkById(200, function ($rows) use ($type, $label): void {
                foreach ($rows as $row) {
                    $entries = PaymentEntry::query()->where('payable_type', $type)->where('payable_id', $row->id)->where('direction', 'in')->get();

                    if ($row->payment_origin === PaymentOriginEnum::FREE->value) {
                        if ($entries->isNotEmpty()) {
                            $this->violations[] = "{$label} #{$row->id} is free but has payment lines";
                        }

                        continue;
                    }

                    if ($entries->isEmpty()) {
                        $this->violations[] = "{$label} #{$row->id} is paid but has no payment lines";

                        continue;
                    }

                    if ($entries->contains(fn (PaymentEntry $e): bool => $e->rate_incomplete)) {
                        continue;
                    }

                    if ($row->price_base_amount === null) {
                        continue; // exactness is only claimed where a base price was recorded
                    }

                    $total = ExactMath::sum($entries->map(fn (PaymentEntry $e): BigRational => ExactMath::value($e->amount, (string) $e->rate_applied)));

                    if (! $total->isEqualTo((int) $row->price_base_amount)) {
                        $this->violations[] = sprintf(
                            '%s #%d lines worth %s but base price is %d',
                            $label,
                            $row->id,
                            ExactMath::format($total),
                            $row->price_base_amount,
                        );
                    }
                }
            });
    }

    /**
     * A row that says an amount was paid, but was never stamped by the payment service and has no line:
     * the client counts as a buyer while the money is in no report.
     *
     * @param  Builder<Model>  $query
     */
    private function verifyUnrecordedPurchases($query, string $type, string $label): void
    {
        $query->whereNull('payment_origin')
            ->where('paid_amount', '>', 0)
            ->whereNotIn('id', PaymentEntry::query()->select('payable_id')->where('payable_type', $type)->where('direction', 'in'))
            ->chunkById(200, function ($rows) use ($label): void {
                foreach ($rows as $row) {
                    $this->violations[] = "{$label} #{$row->id} says {$row->paid_amount} was paid but has no payment lines";
                }
            });
    }

    /**
     * Refunded value may never exceed the value received (complete-rate rows only).
     *
     * @param  Builder<Model>  $query
     */
    private function verifyRefundCaps($query, string $label): void
    {
        $refunds = app(RefundPaymentService::class);

        $query->whereIn('id', Refund::query()->select('refundable_id')->whereIn('refundable_type', $label === 'booking'
            ? [Booking::class, 'bookings']
            : [MerchandiseOrder::class, 'merchandise_orders']))
            ->chunkById(200, function ($rows) use ($refunds, $label): void {
                foreach ($rows as $row) {
                    $context = $refunds->context($row);

                    if ($context->incomplete) {
                        foreach ($context->remainingByCurrency as $currencyId => $left) {
                            if ($left < 0) {
                                $this->violations[] = "{$label} #{$row->id} refunded more than received in currency {$currencyId}";
                            }
                        }

                        continue;
                    }

                    if ($context->valueRemaining !== null && $context->valueRemaining->isNegative()) {
                        $this->violations[] = "{$label} #{$row->id} refunded value exceeds received value by " . ExactMath::format($context->valueRemaining->abs());
                    }
                }
            });
    }

    /**
     * A customer's unconfirmed mobile purchase is not money: no ledger lines, no credits, and an
     * ACTIVE booking must never still say `pending`.
     */
    private function verifyPendingPurchases(): void
    {
        Booking::query()
            ->where(fn ($q) => $q->where('status', BookingStatusEnum::PENDING_PAYMENT->value)
                ->orWhere('payment_origin', PaymentOriginEnum::PENDING->value))
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $isPending = $row->status === BookingStatusEnum::PENDING_PAYMENT;

                    if ($isPending && PaymentEntry::query()->where('payable_type', PaymentEntry::TYPE_BOOKING)->where('payable_id', $row->id)->exists()) {
                        $this->violations[] = "booking #{$row->id} is pending payment but has payment lines";
                    }

                    if ($isPending && $row->remaining_credits > 0) {
                        $this->violations[] = "booking #{$row->id} is pending payment but holds {$row->remaining_credits} usable credit(s)";
                    }

                    if (! $isPending && $row->payment_origin === PaymentOriginEnum::PENDING->value && $row->status !== BookingStatusEnum::CANCELLED) {
                        $this->violations[] = "booking #{$row->id} is {$row->status->value} but still marked as pending payment";
                    }
                }
            });
    }

    private function verifyExpenses(): void
    {
        ClubExpense::query()
            ->where('payment_origin', PaymentOriginEnum::PAID->value)
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $expense) {
                    $count = PaymentEntry::query()->where('payable_type', PaymentEntry::TYPE_CLUB_EXPENSE)->where('payable_id', $expense->id)->count();

                    if ($count === 0) {
                        $this->violations[] = "club expense #{$expense->id} is paid but has no payment lines";
                    }
                }
            });
    }

    private function verifyEntryShape(): void
    {
        $bad = PaymentEntry::query()
            ->where('amount', '<=', 0)
            ->orWhere(fn ($q) => $q->where('rate_incomplete', false)->whereNull('rate_applied'))
            ->count();

        if ($bad > 0) {
            $this->violations[] = "{$bad} ledger entr(ies) with an invalid amount or missing rate";
        }
    }

    private function legacyReport(): void
    {
        $this->newLine();
        $this->info('Legacy migration integrity report');

        $tables = [
            ['bookings', 'paid_amount', 'currency_id', PaymentEntry::TYPE_BOOKING, 'in', ''],
            ['merchandise_orders', 'paid_amount', 'currency_id', PaymentEntry::TYPE_MERCHANDISE_ORDER, 'in', 'AND deleted_at IS NULL'],
            ['refunds', 'amount', 'currency_id', PaymentEntry::TYPE_REFUND, 'out', ''],
            ['club_expenses', 'amount', 'currency_id', PaymentEntry::TYPE_CLUB_EXPENSE, 'out', ''],
        ];

        $rows = [];

        foreach ($tables as [$table, $amountCol, $currencyCol, $type, $direction, $extra]) {
            $legacy = "payment_origin = 'legacy' {$extra}";
            $eligible = (int) DB::scalar("SELECT COUNT(*) FROM {$table} WHERE {$legacy}");
            $migrated = (int) DB::scalar('SELECT COUNT(*) FROM payment_entries WHERE is_legacy = 1 AND payable_type = ?', [$type]);
            $noRecord = (int) DB::scalar("SELECT COUNT(*) FROM {$table} WHERE payment_origin = 'legacy_unrecorded' AND {$amountCol} IS NULL {$extra}");
            $noCurrency = (int) DB::scalar("SELECT COUNT(*) FROM {$table} WHERE payment_origin = 'legacy_unrecorded' AND {$amountCol} > 0 {$extra}");
            $incomplete = (int) DB::scalar('SELECT COUNT(*) FROM payment_entries WHERE is_legacy = 1 AND rate_incomplete = 1 AND payable_type = ?', [$type]);

            // Checksum per currency: source column sum equals ledger sum (integers, exact).
            $mismatch = 0;
            foreach (DB::select("SELECT {$currencyCol} AS cid, SUM({$amountCol}) AS total FROM {$table} WHERE {$legacy} GROUP BY {$currencyCol}") as $src) {
                $ledger = (int) DB::scalar('SELECT COALESCE(SUM(amount),0) FROM payment_entries WHERE is_legacy = 1 AND payable_type = ? AND currency_id = ?', [$type, $src->cid]);

                if ((int) $src->total !== $ledger) {
                    $mismatch++;
                    $this->violations[] = "legacy checksum differs for {$table} currency {$src->cid}: source {$src->total} vs ledger {$ledger}";
                }
            }

            if ($eligible !== $migrated) {
                $this->violations[] = "legacy migration for {$table}: {$eligible} eligible but {$migrated} migrated";
            }

            $rows[] = [$table, $eligible, $migrated, $incomplete, $noRecord, $noCurrency, $mismatch];
        }

        $this->table(['table', 'eligible', 'migrated', 'rate_incomplete', 'no amount (skipped)', 'no currency (skipped)', 'checksum mismatches'], $rows);

        $incompleteRows = PaymentEntry::query()->where('is_legacy', true)->where('rate_incomplete', true)->limit(50)->get(['payable_type', 'payable_id', 'currency_code', 'amount', 'occurred_at']);

        if ($incompleteRows->isNotEmpty()) {
            $this->warn('Entries flagged with incomplete historical exchange-rate data (first 50):');
            $this->table(['type', 'id', 'currency', 'amount', 'date'], $incompleteRows->map(fn ($e) => [$e->payable_type, $e->payable_id, $e->currency_code, $e->amount, (string) $e->occurred_at])->all());
        }
    }
}
