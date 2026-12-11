<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rate changes and back-dated manual rates no longer take a reason: the audit keeps who, when,
 * old and new rate (and ip). Drops the column from both audit tables.
 *
 * down() restores the columns as nullable; the dropped reason text is not recoverable.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['exchange_rate_audits', 'rate_override_audits'] as $tableName) {
            if (Schema::hasColumn($tableName, 'reason')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn('reason');
                });
            }
        }
    }

    public function down(): void
    {
        Schema::table('exchange_rate_audits', function (Blueprint $table): void {
            if (! Schema::hasColumn('exchange_rate_audits', 'reason')) {
                $table->text('reason')->nullable()->after('changed_by');
            }
        });

        Schema::table('rate_override_audits', function (Blueprint $table): void {
            if (! Schema::hasColumn('rate_override_audits', 'reason')) {
                $table->text('reason')->nullable()->after('actor_id');
            }
        });
    }
};
