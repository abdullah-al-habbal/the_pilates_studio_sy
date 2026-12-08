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
        Schema::create('exchange_rate_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('old_rate', 20, 8)->nullable();
            $table->decimal('new_rate', 20, 8);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('changed_at')->useCurrent();
            $table->index(['currency_id', 'changed_at']);
        });

        Schema::create('rate_override_audits', function (Blueprint $table): void {
            $table->id();
            $table->string('payable_type', 32)->nullable();
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('system_rate', 20, 8);
            $table->decimal('applied_rate', 20, 8);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['payable_type', 'payable_id']);
        });

        Schema::create('payment_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('direction', 3)->comment('in | out');
            $table->string('payable_type', 32)->comment('booking | merchandise_order | refund | club_expense');
            $table->unsignedBigInteger('payable_id');
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('currency_code', 10);
            $table->unsignedTinyInteger('decimal_places');
            $table->unsignedBigInteger('amount')->comment('Whole currency units');
            $table->decimal('rate_applied', 20, 8)->nullable()
                ->comment('Units of this currency per 1 base unit; NULL only when rate_incomplete');
            $table->string('rate_source', 24)
                ->comment('system | original_rate | manual_override | legacy_snapshot | legacy_missing');
            $table->foreignId('rate_override_audit_id')->nullable()
                ->constrained('rate_override_audits')->nullOnDelete();
            $table->boolean('is_legacy')->default(false);
            $table->boolean('rate_incomplete')->default(false);
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['payable_type', 'payable_id', 'currency_id'], 'uq_payment_entry_line');
            $table->index(['payable_type', 'payable_id'], 'idx_payment_entry_payable');
            $table->index(['direction', 'occurred_at'], 'idx_payment_entry_flow');
            $table->index('currency_id');
        });

        DB::statement('ALTER TABLE payment_entries ADD CONSTRAINT chk_pe_amount CHECK (amount > 0)');
        DB::statement("ALTER TABLE payment_entries ADD CONSTRAINT chk_pe_direction CHECK (direction IN ('in','out'))");
        DB::statement('ALTER TABLE payment_entries ADD CONSTRAINT chk_pe_rate CHECK (rate_incomplete = (rate_applied IS NULL))');
        DB::statement('ALTER TABLE payment_entries ADD CONSTRAINT chk_pe_rate_positive CHECK (rate_applied IS NULL OR rate_applied > 0)');

        foreach (['bookings', 'merchandise_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->unsignedBigInteger('price_base_amount')->nullable()
                    ->comment('Whole base-currency price at purchase time; NULL for legacy rows');
                $table->string('payment_origin', 24)->nullable()
                    ->comment('paid | free | legacy | legacy_unrecorded');
                $table->string('purchase_idempotency_key', 64)->nullable()->unique();
            });
        }

        Schema::table('refunds', function (Blueprint $table): void {
            $table->unsignedBigInteger('currency_id')->nullable()->change();
            $table->unsignedBigInteger('amount')->nullable()->change();
            $table->string('payment_origin', 24)->nullable();
            $table->string('purchase_idempotency_key', 64)->nullable()->unique();
            $table->string('target_kind', 24)->nullable()
                ->comment('whole_base | full_remaining | legacy_same_currency');
            $table->unsignedBigInteger('target_base_amount')->nullable();
            $table->unsignedBigInteger('suggested_base_amount')->nullable();
            $table->json('suggestion_context')->nullable();
        });

        Schema::table('club_expenses', function (Blueprint $table): void {
            $table->unsignedBigInteger('currency_id')->nullable()->change();
            $table->unsignedBigInteger('amount')->nullable()->change();
            $table->string('payment_origin', 24)->nullable();
            $table->string('purchase_idempotency_key', 64)->nullable()->unique();
        });
    }

    public function down(): void
    {
        // Forward-only once real money was recorded: the ledger is the only record of multi-currency
        // purchases (their legacy summary columns are NULL), and dropping it would destroy that history.
        if (Schema::hasTable('payment_entries') && DB::table('payment_entries')->where('is_legacy', false)->exists()) {
            throw new RuntimeException(
                'Refusing to drop payment_entries: it holds payments recorded after the migration. Restore from a backup instead.',
            );
        }

        Schema::table('club_expenses', function (Blueprint $table): void {
            $table->dropUnique(['purchase_idempotency_key']);
            $table->dropColumn(['payment_origin', 'purchase_idempotency_key']);
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropUnique(['purchase_idempotency_key']);
            $table->dropColumn([
                'payment_origin', 'purchase_idempotency_key', 'target_kind',
                'target_base_amount', 'suggested_base_amount', 'suggestion_context',
            ]);
        });

        foreach (['bookings', 'merchandise_orders'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropUnique(['purchase_idempotency_key']);
                $table->dropColumn(['price_base_amount', 'payment_origin', 'purchase_idempotency_key']);
            });
        }

        Schema::dropIfExists('payment_entries');
        Schema::dropIfExists('rate_override_audits');
        Schema::dropIfExists('exchange_rate_audits');
    }
};
