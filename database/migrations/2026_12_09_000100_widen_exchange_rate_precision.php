<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Exchange rates become DECIMAL(20,8) everywhere. This is a lossless widening of
 * currencies.exchange_rate (15,4) and the (12,6) snapshot columns: no value changes.
 * Exactness never depended on scale; the extra headroom keeps 5-6 dp legacy snapshots
 * and sub-1 rates (e.g. KWD 0.3066) representable. Input validation stays at 4 dp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('currencies', function (Blueprint $table): void {
            $table->decimal('exchange_rate', 20, 8)->default(1)->change();
        });

        foreach (['bookings', 'merchandise_orders', 'refunds'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->decimal('exchange_rate_snapshot', 20, 8)->nullable()->change();
            });
        }

        Schema::table('club_expenses', function (Blueprint $table): void {
            $table->decimal('exchange_rate_snapshot', 20, 8)->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('club_expenses', function (Blueprint $table): void {
            $table->dropColumn('exchange_rate_snapshot');
        });

        // Not narrowed back: narrowing could truncate values written after the widening.
    }
};
