<?php

declare(strict_types=1);

use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\CenterMerchandise;
use App\Models\CenterMerchandiseCategory;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Currency;
use App\Models\Instructor;
use App\Models\Language;
use App\Models\MerchandiseOrder;
use App\Models\NotificationTemplate;
use App\Models\Package;
use App\Models\RecurrencePattern;
use App\Models\StaticPage;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\UrgentVacancyNotification;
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
$staff = User::factory()->admin()->create(['fullname' => 'Browser Admin', 'email' => 'browser@example.test', 'password' => 'password']);
foreach (['Reformer Foundations', '<b>Tower</b>'] as $title) {
    $staff->notify(new UrgentVacancyNotification('Urgent: a spot opened close to class time', "{$title} on Dec 25, 2026 at 6:00 PM has a free spot and 2 client(s) waiting.", '/admin/scheduler', 'Open scheduler'));
}

// Studio and sales records, long names included so that wrapping is really tested.
$client = User::factory()->create(['fullname' => 'Nour Alexandra Haddad-Abdulrahman']);
$package = Package::factory()->create();
$booking = Booking::factory()->create(['user_id' => $client->id, 'package_id' => $package->id, 'status' => 'active', 'remaining_credits' => 4, 'expires_at' => now()->addYear()]);
$class = Classes::withoutEvents(fn () => Classes::factory()->create(['instructor_id' => Instructor::query()->value('id'), 'class_category_id' => ClassCategory::query()->value('id'), 'title' => ['en' => 'Reformer Foundations', 'ar' => 'أساسيات الريفورمر'], 'total_spots' => 1]));
$session = ClassSession::factory()->create(['class_id' => $class->id, 'date' => now()->addWeek()->toDateString(), 'total_spots' => 1]);
// One class in the past, for recording an old purchase.
ClassSession::factory()->create(['class_id' => $class->id, 'date' => now()->subDays(10)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'total_spots' => 5]);
BookingSession::factory()->create(['booking_id' => $booking->id, 'class_session_id' => $session->id, 'status' => 'reserved']);
WaitlistEntry::factory()->create(['class_session_id' => $session->id, 'user_id' => User::factory()->create()->id, 'joined_at' => now()->subHour()]);
CenterMerchandise::factory()->create();

// lists.mjs: enough for a second page, one item that can be sold, and a name that must stay text.
foreach (range('A', 'X') as $letter) {
    User::factory()->create(['fullname' => 'Paged Client ' . str_repeat($letter, 4)]); // no digits: phone numbers are searched too
}
User::factory()->create(['fullname' => '<img src="x" onerror="window.injected = 1">']);
CenterMerchandise::factory()->create(['name' => ['en' => 'Grip Socks', 'ar' => 'جوارب مانعة للانزلاق'], 'stock_quantity' => 9])
    ->prices()->create(['currency_id' => Currency::query()->where('code', strtoupper((string) config('currency.base_currency')))->value('id'), 'amount' => 12]);
MerchandiseOrder::factory()->create(['customer_id' => $client->id]);
