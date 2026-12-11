<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-session waitlist.
 *
 * waitlist_entries   one client waiting for one class session (FIFO by joined_at, id)
 * waitlist_vacancies one seat that became free while clients were waiting
 * waitlist_offers    one vacancy offered to one entry, with a response deadline
 *
 * Entries point at the user, not a booking: the booking that pays is only known when a seat is
 * claimed, and a booking id changes on renewal or freeze-resume.
 *
 * class_session_id cascades: a session is only hard-deleted with its class (force delete, schedule
 * regeneration), which the booking guard allows once no booking_sessions remain. Waitlist history
 * must not block that.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('waitlist_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 40)->default('waiting');
            $table->timestamp('joined_at')->comment('Queue order; ties broken by id');
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete()
                ->comment('Package that paid for the seat, set when the seat is won');
            $table->foreignId('booking_session_id')->nullable()->constrained('booking_sessions')->nullOnDelete()
                ->comment('Reservation the client got through the waitlist');
            $table->unsignedBigInteger('accepted_offer_id')->nullable()
                ->comment('waitlist_offers.id that won the seat (no FK: offers reference entries)');
            $table->foreignId('added_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('removed_by_admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->comment('When the entry reached a final status');
            $table->timestamps();

            $table->unsignedBigInteger('active_user_id')
                ->nullable()
                ->storedAs("CASE WHEN status IN ('waiting', 'offered') THEN user_id ELSE NULL END")
                ->comment('One live entry per user per session');

            $table->unique(['class_session_id', 'active_user_id'], 'unique_live_waitlist_entry');
            $table->index(['class_session_id', 'status', 'joined_at', 'id'], 'idx_waitlist_queue');
            $table->index(['user_id', 'status'], 'idx_waitlist_user_status');
        });

        Schema::create('waitlist_vacancies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('class_session_id')->constrained('class_sessions')->cascadeOnDelete();
            $table->string('source', 40)->comment('cancellation | capacity_raise | reservation_deleted');
            $table->foreignId('freed_by_booking_session_id')->nullable()->constrained('booking_sessions')->nullOnDelete();
            $table->string('mode', 20)->comment('auto | urgent');
            $table->string('status', 20)->default('open')->comment('open | filled | unfilled | withdrawn');
            $table->string('close_reason', 40)->nullable();
            $table->string('filled_via', 40)->nullable()->comment('waitlist_claim | admin_assign | public_booking');
            $table->unsignedBigInteger('filled_offer_id')->nullable();
            $table->foreignId('filled_entry_id')->nullable()->constrained('waitlist_entries')->nullOnDelete();
            $table->foreignId('filled_booking_session_id')->nullable()->constrained('booking_sessions')->nullOnDelete();
            $table->unsignedSmallInteger('waiting_count_at_open')->comment('Live entries when the seat freed');
            $table->unsignedInteger('required_minutes_at_open')->comment('(eligible waiting x response) + travel buffer');
            $table->timestamp('urgent_notified_at')->nullable()->comment('Admin alert sent; prevents repeats');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['class_session_id', 'status'], 'idx_vacancy_session_status');
        });

        Schema::create('waitlist_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vacancy_id')->constrained('waitlist_vacancies')->cascadeOnDelete();
            $table->foreignId('entry_id')->constrained('waitlist_entries')->cascadeOnDelete();
            $table->string('status', 30)->default('pending');
            $table->timestamp('offered_at');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('push_sent_at')->nullable()->comment('NULL when the client had no FCM token');
            $table->timestamps();

            $table->unsignedBigInteger('pending_entry_id')
                ->nullable()
                ->storedAs("CASE WHEN status = 'pending' THEN entry_id ELSE NULL END")
                ->comment('At most one pending offer per entry');

            $table->unique(['pending_entry_id'], 'unique_pending_offer_per_entry');
            $table->index(['status', 'expires_at'], 'idx_offer_status_expires');
            $table->index('vacancy_id', 'idx_offer_vacancy');
        });

        $now = now();

        // An earlier draft of this migration added an on/off row. The waitlist is always on now;
        // remove the row wherever that draft ran so it cannot reappear in App Settings.
        DB::table('app_settings')->where('key', 'waitlist_enabled')->delete();

        // insertOrIgnore, not the seeder: AppSettingSeeder uses updateOrCreate and would reset
        // values an admin has changed. No on/off row: the waitlist is always on.
        DB::table('app_settings')->insertOrIgnore([
            ['key' => 'waitlist_response_minutes', 'value' => '30', 'type' => 'number', 'description' => 'Minutes a client has to accept a spot that becomes free', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'waitlist_travel_buffer_minutes', 'value' => '60', 'type' => 'number', 'description' => 'Minutes a client needs to reach the studio before the class', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'waitlist_join_requires_credits', 'value' => 'true', 'type' => 'boolean', 'description' => 'Joining a waitlist needs an active package with credits', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'waitlist_max_active_per_user', 'value' => '5', 'type' => 'number', 'description' => 'Most waitlists one client can be on at the same time (0 = no limit)', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'waitlist_allow_inside_cancellation_window', 'value' => 'true', 'type' => 'boolean', 'description' => 'Clients can join a waitlist in the last 24 hours before the class', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        DB::table('app_settings')->whereIn('key', [
            'waitlist_response_minutes',
            'waitlist_travel_buffer_minutes',
            'waitlist_join_requires_credits',
            'waitlist_max_active_per_user',
            'waitlist_allow_inside_cancellation_window',
        ])->delete();

        Schema::dropIfExists('waitlist_offers');
        Schema::dropIfExists('waitlist_vacancies');
        Schema::dropIfExists('waitlist_entries');
    }
};
