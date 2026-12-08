<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Copies every safely identifiable historical payment into the append-only ledger.
 *
 * Rules (see docs/finance/payment-ledger.md):
 *  - A payment is migrated when amount > 0 and the currency row exists. Nothing else is required.
 *  - A missing/zero exchange_rate_snapshot never removes a row: the entry keeps amount, currency
 *    and date, stores rate NULL, rate_source = legacy_missing, rate_incomplete = 1. No rate is
 *    ever guessed from today's currency rate.
 *  - Source columns are never modified. Idempotent: NOT EXISTS + UNIQUE(payable, currency).
 *  - Plain SQL only: no division, no rounding, no float.
 */
return new class extends Migration
{
    private const COLUMNS = 'direction, payable_type, payable_id, currency_id, currency_code, decimal_places, '
        . 'amount, rate_applied, rate_source, is_legacy, rate_incomplete, handled_by, occurred_at, created_at';

    public function up(): void
    {
        DB::transaction(function (): void {
            $this->backfillBookings();
            $this->backfillMerchandiseOrders();
            $this->backfillRefunds();
            $this->backfillExpenses();
        });

        Log::info('Payment ledger legacy backfill finished', [
            'legacy_entries' => DB::table('payment_entries')->where('is_legacy', true)->count(),
            'rate_incomplete' => DB::table('payment_entries')->where('is_legacy', true)->where('rate_incomplete', true)->count(),
        ]);
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            DB::table('payment_entries')->where('is_legacy', true)->delete();

            foreach (['bookings', 'merchandise_orders', 'refunds', 'club_expenses'] as $table) {
                DB::table($table)->whereIn('payment_origin', ['legacy', 'legacy_unrecorded'])->update(['payment_origin' => null]);
            }
        });
    }

    private function rateExpr(string $col): string
    {
        return "CASE WHEN {$col} IS NOT NULL AND {$col} > 0 THEN {$col} ELSE NULL END";
    }

    private function sourceExpr(string $col): string
    {
        return "CASE WHEN {$col} IS NOT NULL AND {$col} > 0 THEN 'legacy_snapshot' ELSE 'legacy_missing' END";
    }

    private function incompleteExpr(string $col): string
    {
        return "CASE WHEN {$col} IS NOT NULL AND {$col} > 0 THEN 0 ELSE 1 END";
    }

    private function backfillBookings(): void
    {
        $rate = $this->rateExpr('b.exchange_rate_snapshot');
        $source = $this->sourceExpr('b.exchange_rate_snapshot');
        $incomplete = $this->incompleteExpr('b.exchange_rate_snapshot');

        DB::statement(
            'INSERT INTO payment_entries (' . self::COLUMNS . ') '
            . "SELECT 'in', 'booking', b.id, b.currency_id, c.code, c.decimal_places, b.paid_amount, "
            . "{$rate}, {$source}, 1, {$incomplete}, b.created_by, b.purchased_at, NOW() "
            . 'FROM bookings b JOIN currencies c ON c.id = b.currency_id '
            . 'WHERE b.paid_amount > 0 AND b.currency_id IS NOT NULL '
            . "AND NOT EXISTS (SELECT 1 FROM payment_entries e WHERE e.payable_type = 'booking' "
            . 'AND e.payable_id = b.id AND e.currency_id = b.currency_id)',
        );

        DB::statement(
            'UPDATE bookings b SET b.payment_origin = CASE '
            . "WHEN b.paid_amount > 0 AND b.currency_id IS NOT NULL THEN 'legacy' "
            . "WHEN b.paid_amount = 0 THEN 'free' ELSE 'legacy_unrecorded' END "
            . 'WHERE b.payment_origin IS NULL',
        );
    }

    private function backfillMerchandiseOrders(): void
    {
        $rate = $this->rateExpr('o.exchange_rate_snapshot');
        $source = $this->sourceExpr('o.exchange_rate_snapshot');
        $incomplete = $this->incompleteExpr('o.exchange_rate_snapshot');

        DB::statement(
            'INSERT INTO payment_entries (' . self::COLUMNS . ') '
            . "SELECT 'in', 'merchandise_order', o.id, o.currency_id, c.code, c.decimal_places, o.paid_amount, "
            . "{$rate}, {$source}, 1, {$incomplete}, o.created_by, o.ordered_at, NOW() "
            . 'FROM merchandise_orders o JOIN currencies c ON c.id = o.currency_id '
            . 'WHERE o.deleted_at IS NULL AND o.paid_amount > 0 AND o.currency_id IS NOT NULL '
            . "AND NOT EXISTS (SELECT 1 FROM payment_entries e WHERE e.payable_type = 'merchandise_order' "
            . 'AND e.payable_id = o.id AND e.currency_id = o.currency_id)',
        );

        DB::statement(
            'UPDATE merchandise_orders o SET o.payment_origin = CASE '
            . "WHEN o.paid_amount > 0 AND o.currency_id IS NOT NULL THEN 'legacy' "
            . "WHEN o.paid_amount = 0 THEN 'free' ELSE 'legacy_unrecorded' END "
            . 'WHERE o.payment_origin IS NULL AND o.deleted_at IS NULL',
        );
    }

    private function backfillRefunds(): void
    {
        $rate = $this->rateExpr('r.exchange_rate_snapshot');
        $source = $this->sourceExpr('r.exchange_rate_snapshot');
        $incomplete = $this->incompleteExpr('r.exchange_rate_snapshot');

        DB::statement(
            'INSERT INTO payment_entries (' . self::COLUMNS . ') '
            . "SELECT 'out', 'refund', r.id, r.currency_id, c.code, c.decimal_places, r.amount, "
            . "{$rate}, {$source}, 1, {$incomplete}, r.refunded_by, r.refunded_at, NOW() "
            . 'FROM refunds r JOIN currencies c ON c.id = r.currency_id '
            . 'WHERE r.amount > 0 AND r.currency_id IS NOT NULL '
            . "AND NOT EXISTS (SELECT 1 FROM payment_entries e WHERE e.payable_type = 'refund' "
            . 'AND e.payable_id = r.id AND e.currency_id = r.currency_id)',
        );

        DB::statement(
            'UPDATE refunds r SET r.payment_origin = CASE '
            . "WHEN r.amount > 0 AND r.currency_id IS NOT NULL THEN 'legacy' "
            . "WHEN r.amount = 0 THEN 'free' ELSE 'legacy_unrecorded' END "
            . 'WHERE r.payment_origin IS NULL',
        );
    }

    private function backfillExpenses(): void
    {
        // Expenses never stored a rate: every legacy expense entry is rate_incomplete.
        DB::statement(
            'INSERT INTO payment_entries (' . self::COLUMNS . ') '
            . "SELECT 'out', 'club_expense', x.id, x.currency_id, c.code, c.decimal_places, x.amount, "
            . "NULL, 'legacy_missing', 1, 1, x.recorded_by, x.expense_date, NOW() "
            . 'FROM club_expenses x JOIN currencies c ON c.id = x.currency_id '
            . 'WHERE x.amount > 0 AND x.currency_id IS NOT NULL '
            . "AND NOT EXISTS (SELECT 1 FROM payment_entries e WHERE e.payable_type = 'club_expense' "
            . 'AND e.payable_id = x.id AND e.currency_id = x.currency_id)',
        );

        DB::statement(
            'UPDATE club_expenses x SET x.payment_origin = CASE '
            . "WHEN x.amount > 0 AND x.currency_id IS NOT NULL THEN 'legacy' "
            . "WHEN x.amount = 0 THEN 'free' ELSE 'legacy_unrecorded' END "
            . 'WHERE x.payment_origin IS NULL',
        );
    }
};
