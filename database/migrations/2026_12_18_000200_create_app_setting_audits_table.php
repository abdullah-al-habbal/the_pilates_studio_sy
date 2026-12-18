<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who changed which app setting, when, from what to what. Append-only (AppSettingAudit), like exchange_rate_audits. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_setting_audits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('app_setting_id')->nullable()->constrained('app_settings')->nullOnDelete();
            $table->string('setting_key');
            $table->json('old_values');
            $table->json('new_values');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('changed_at')->useCurrent();
            $table->index(['setting_key', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_setting_audits');
    }
};
