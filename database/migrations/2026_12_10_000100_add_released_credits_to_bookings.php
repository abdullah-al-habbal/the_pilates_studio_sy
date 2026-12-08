<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedInteger('released_credits')->default(0)->after('remaining_credits')
                ->comment('Credits taken out of the booking WITHOUT being used: refunded, or carried to a freeze-resume booking');
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->boolean('closed_booking')->nullable()
                ->comment('Booking refunds: whether this refund cancelled the booking; NULL for legacy and merchandise rows');
        });

        // Closed bookings (cancelled with nothing left) were zeroed by refund / freeze-resume.
        // Credits that were not backed by a live reservation were released, not consumed.
        DB::statement(<<<'SQL'
            UPDATE bookings b
            SET b.released_credits = GREATEST(
                0,
                b.total_credits - (
                    SELECT COUNT(*) FROM booking_sessions bs
                    WHERE bs.booking_id = b.id AND bs.status = 'reserved'
                )
            )
            WHERE b.status = 'cancelled' AND b.remaining_credits = 0
        SQL);
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropColumn('closed_booking');
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('released_credits');
        });
    }
};
