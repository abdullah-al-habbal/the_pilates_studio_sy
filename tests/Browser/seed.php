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
use App\Models\ClubExpense;
use App\Models\ClubExpenseCategory;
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

// A client of many years: what holds a lot of data must stay easy to read.
$base = Currency::query()->where('code', strtoupper((string) config('currency.base_currency')))->value('id');
$morning = Classes::withoutEvents(fn () => Classes::factory()->create(['instructor_id' => $class->instructor_id, 'class_category_id' => $class->class_category_id, 'title' => ['en' => 'Morning Stretch', 'ar' => 'تمدد الصباح'], 'status' => 'inactive', 'total_spots' => 5]));
$regular = User::factory()->create(['fullname' => 'Regular Client']);
$item = CenterMerchandise::factory()->create(['stock_quantity' => 500]);
foreach (range(24, 1) as $month) {
    $bought = now()->subMonths($month + 1);
    $old = Booking::factory()->exhausted()->create(['user_id' => $regular->id, 'package_id' => $package->id, 'currency_id' => $base, 'purchased_at' => $bought, 'expires_at' => $bought->copy()->addMonth()]);
    $past = ClassSession::factory()->create(['class_id' => $morning->id, 'date' => $bought->copy()->addDays(3)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'total_spots' => 5]);
    BookingSession::factory()->attended()->create(['booking_id' => $old->id, 'class_session_id' => $past->id]);
    MerchandiseOrder::factory()->create(['customer_id' => $regular->id, 'merchandise_id' => $item->id, 'currency_id' => $base, 'ordered_at' => $bought]);
    AppNotification::query()->create(['user_id' => $regular->id, 'type' => 'text', 'title' => ['en' => "Offer {$month}", 'ar' => "عرض {$month}"], 'message' => ['en' => 'Message', 'ar' => 'رسالة'], 'data' => []]);
}
// More classes on one package than are shown at first.
foreach (range(1, 11) as $day) {
    $past = ClassSession::factory()->create(['class_id' => $morning->id, 'date' => now()->subDays(40 + $day)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'total_spots' => 5]);
    BookingSession::factory()->attended()->create(['booking_id' => $old->id, 'class_session_id' => $past->id]);
}

// lists.mjs: enough for a second page, one item that can be sold, and a name that must stay text.
foreach (range('A', 'X') as $letter) {
    User::factory()->create(['fullname' => 'Paged Client ' . str_repeat($letter, 4)]); // no digits: phone numbers are searched too
}
User::factory()->create(['fullname' => '<img src="x" onerror="window.injected = 1">']);
CenterMerchandise::factory()->create(['name' => ['en' => 'Grip Socks', 'ar' => 'جوارب مانعة للانزلاق'], 'stock_quantity' => 9])
    ->prices()->create(['currency_id' => Currency::query()->where('code', strtoupper((string) config('currency.base_currency')))->value('id'), 'amount' => 12]);
MerchandiseOrder::factory()->create(['customer_id' => $client->id]);

// links.mjs: one client with everything that can be opened, one frozen, one who has asked for a package, an expense to
// decide on and a deleted class.
$base = ['currency_id' => $base, 'paid_amount' => 100];
$linked = User::factory()->create(['fullname' => 'Linked Client']);
$paid = Booking::factory()->create([...$base, 'user_id' => $linked->id, 'package_id' => $package->id, 'total_credits' => 8, 'remaining_credits' => 6, 'purchased_at' => now()->subWeek(), 'expires_at' => now()->addYear()]);
$later = ClassSession::factory()->create(['class_id' => $morning->id, 'date' => now()->addDays(9)->toDateString(), 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'total_spots' => 5]);
BookingSession::factory()->create(['booking_id' => $paid->id, 'class_session_id' => $later->id, 'status' => 'reserved']);
WaitlistEntry::factory()->create(['class_session_id' => $session->id, 'user_id' => $linked->id]);
MerchandiseOrder::factory()->create(['customer_id' => $linked->id, 'merchandise_id' => $item->id, 'currency_id' => $base['currency_id']]);
Booking::factory()->frozen()->create([...$base, 'user_id' => User::factory()->create(['fullname' => 'Frozen Client'])->id, 'package_id' => $package->id, 'remaining_credits' => 3, 'expires_at' => now()->addYear()]);
Booking::factory()->create(['user_id' => User::factory()->create(['fullname' => 'Pending Client'])->id, 'package_id' => $package->id, 'status' => 'pending_payment', 'paid_amount' => null, 'currency_id' => null, 'purchased_at' => now()]);
ClubExpense::factory()->create(['currency_id' => $base['currency_id'], 'category_id' => ClubExpenseCategory::factory(), 'recorded_by' => $staff->id]);
Classes::withoutEvents(fn () => Classes::factory()->create(['title' => ['en' => 'Deleted Class', 'ar' => 'حصة محذوفة'], 'status' => 'inactive', 'instructor_id' => $class->instructor_id, 'class_category_id' => $class->class_category_id]))->delete();
