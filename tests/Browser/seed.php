<?php

declare(strict_types=1);

use App\Models\AppNotification;
use App\Models\CenterMerchandiseCategory;
use App\Models\ClassCategory;
use App\Models\Currency;
use App\Models\Instructor;
use App\Models\Language;
use App\Models\NotificationTemplate;
use App\Models\RecurrencePattern;
use App\Models\StaticPage;
use App\Models\User;
use Database\Seeders\AppSettingSeeder;
use Database\Seeders\TestimonialSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

// Data for tests/Browser/run.sh. Refuses to write anywhere but in the database that script has just created.
require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== ($argv[1] ?? null) || ! str_starts_with($argv[1], 'pilates_browser_tmp_')) {
    fwrite(STDERR, "Not the temporary database.\n");
    exit(1);
}

foreach (['en' => true, 'ar' => false] as $code => $default) {
    Language::query()->firstWhere('code', $code) ?? Language::factory()->create(['code' => $code, 'is_active' => true, 'is_default' => $default]);
}

Currency::query()->firstOrCreate(
    ['code' => strtoupper((string) config('currency.base_currency'))],
    ['name' => ['en' => 'US Dollar', 'ar' => 'دولار'], 'symbol' => '$', 'decimal_places' => 2, 'exchange_rate' => 1.0, 'is_active' => true],
);
app(AppSettingSeeder::class)->run();
Model::unguarded(fn () => app(TestimonialSeeder::class)->run()); // as db:seed does
foreach ([['Sarah', 'سارة'], ['Adam', 'آدم']] as [$en, $ar]) {
    Instructor::query()->create(['name' => ['en' => $en, 'ar' => $ar], 'title' => ['en' => 'Coach', 'ar' => 'مدرب']]);
}
StaticPage::query()->create(['slug' => 'about', 'title' => ['en' => 'About', 'ar' => 'من نحن'], 'content' => ['en' => '<p>Welcome</p>', 'ar' => '<p>أهلاً</p>']]);
ClassCategory::query()->create(['name' => ['en' => 'Reformer', 'ar' => 'ريفورمر'], 'slug' => 'reformer', 'color' => '#10b981']);
CenterMerchandiseCategory::query()->create(['name' => ['en' => 'Socks', 'ar' => 'جوارب']]);
NotificationTemplate::query()->create(['key' => 'session_reminder', 'title' => ['en' => 'Reminder', 'ar' => 'تذكير'], 'body' => ['en' => ':class at :time', 'ar' => ':class في :time']]);
RecurrencePattern::query()->create(['name' => 'weekly', 'label' => ['en' => 'Weekly', 'ar' => 'أسبوعياً'], 'interval_days' => 7]);
AppNotification::query()->create(['user_id' => User::factory()->create(['fullname' => 'Lina Client'])->id, 'type' => 'text', 'title' => ['en' => 'Hello', 'ar' => 'أهلاً'], 'message' => ['en' => 'Message', 'ar' => 'رسالة'], 'data' => []]);
User::factory()->mainAdmin()->create(['fullname' => 'Browser Main', 'email' => 'main@example.test', 'password' => 'password']);
User::factory()->admin()->create(['fullname' => 'Browser Admin', 'email' => 'browser@example.test', 'password' => 'password']);
