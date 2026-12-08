<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit trail for mobile purchases: a customer-created booking waits in `pending_payment` until
 * staff confirm the money. Additive and nullable; existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->timestamp('payment_confirmed_at')->nullable()->after('purchased_at')
                ->comment('When staff confirmed the money for a pending_payment booking; NULL otherwise');
            $table->foreignId('payment_confirmed_by')->nullable()->after('payment_confirmed_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_confirmed_by');
            $table->dropColumn('payment_confirmed_at');
        });
    }
};
