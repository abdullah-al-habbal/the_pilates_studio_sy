<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatusEnum;
use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Enums\Finance\PaymentOriginEnum;
use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\CenterMerchandise;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Currency;
use App\Models\Instructor;
use App\Models\MerchandiseOrder;
use App\Models\Package;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Repositories\Eloquent\Booking\BookingEloquentRepository;
use App\Repositories\Eloquent\BookingSession\BookingSessionEloquentRepository;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Repositories\Eloquent\User\UserEloquentRepository;
use App\Services\Booking\BookingFreezeService;
use App\Services\Dashboard\OverviewService;
use App\Services\Dashboard\StatsService;
use App\Services\Reports\BusinessReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Every expected figure below is worked out by hand from the few rows the test creates. */
final class StatisticsAccuracyTest extends TestCase
{
    use RefreshDatabase;

    /** 15:00 in the studio. */
    private const NOW = '2026-03-15 12:00:00';

    private Currency $usd;

    private Currency $syp;

    private Package $package;

    private ?Classes $anyClass = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::NOW);
        $this->usd = Currency::factory()->create(['code' => config('currency.base_currency'), 'exchange_rate' => 1, 'decimal_places' => 2]);
        $this->syp = Currency::factory()->create(['code' => 'SYP', 'exchange_rate' => 100, 'decimal_places' => 0]);
        $this->package = Package::factory()->create(['total_credits' => 10]);
    }

    private function gymClass(array $more = []): Classes
    {
        return Classes::withoutEvents(fn (): Classes => Classes::factory()->create($more + [
            'instructor_id' => Instructor::factory(),
            'class_category_id' => ClassCategory::factory(),
        ]));
    }

    private function classOn(string $date, string $start = '10:00:00', string $end = '11:00:00', array $more = []): ClassSession
    {
        return ClassSession::factory()->create($more + [
            'class_id' => $more['class_id'] ?? ($this->anyClass ??= $this->gymClass())->id,
            'date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'total_spots' => 10,
        ]);
    }

    private function booking(array $more = []): Booking
    {
        return Booking::factory()->create($more + [
            'user_id' => User::factory(),
            'package_id' => $this->package->id,
            'total_credits' => 10,
            'remaining_credits' => 5,
            'expires_at' => null,
            'currency_id' => $this->usd->id,
            'paid_amount' => 100,
        ]);
    }

    /** Without an attendance the row keeps the column default, exactly like a seat somebody just reserved. */
    private function seat(ClassSession $session, ?AttendanceStatusEnum $attendance = null, BookingSessionStatusEnum $status = BookingSessionStatusEnum::RESERVED): BookingSession
    {
        return BookingSession::factory()->create([
            'booking_id' => $this->booking()->id,
            'class_session_id' => $session->id,
            'status' => $status,
        ] + ($attendance === null ? [] : ['attendance_status' => $attendance]));
    }

    private function tile(string $group, string $key): mixed
    {
        $tiles = app(OverviewService::class)->build()['groups'][__("widgets.{$group}.heading")];

        return collect($tiles)->first(fn (array $tile): bool => $tile[0] === __("widgets.{$group}.{$key}"))[1];
    }

    /** @return array<string, mixed> */
    private function report(string $date = '2026-03-15'): array
    {
        $reports = app(BusinessReportService::class);

        return $reports->build($reports->range(['period' => 'daily', 'date' => $date]), [], false);
    }

    private function order(CenterMerchandise $item, Currency $currency, int $paid, int $quantity = 1): MerchandiseOrder
    {
        return MerchandiseOrder::factory()->create([
            'merchandise_id' => $item->id, 'currency_id' => $currency->id, 'paid_amount' => $paid,
            'quantity' => $quantity, 'ordered_at' => self::NOW,
        ]);
    }

    // ------------------------------------------------------------- attendance

    #[Test]
    public function the_attendance_rate_covers_reserved_seats_of_classes_that_ended_in_the_last_thirty_days(): void
    {
        $ended = $this->classOn('2026-03-10');
        $this->seat($ended, AttendanceStatusEnum::ATTENDED);
        $this->seat($ended);
        $this->seat($ended, null, BookingSessionStatusEnum::CANCELLED);
        $this->seat($this->classOn('2026-02-14'), AttendanceStatusEnum::ATTENDED); // first of the 30 days
        $this->seat($this->classOn('2026-02-13'), AttendanceStatusEnum::ATTENDED); // the day before
        $this->seat($this->classOn('2026-03-15', '14:00:00', '15:00:00'), AttendanceStatusEnum::ATTENDED); // just ended
        $this->seat($this->classOn('2026-03-15', '14:30:00', '15:30:00')); // still running
        $this->seat($this->classOn('2026-03-20'));

        $this->assertSame(
            ['attended' => 3, 'missed' => 0, 'unmarked' => 1],
            app(BookingSessionEloquentRepository::class)->recentAttendance(30),
        );

        $tile = app(OverviewService::class)->build()['headline'][4];
        $this->assertSame('100%', $tile[1], 'A seat nobody marked is not an absence.');
        $this->assertStringContainsString('1 seats not marked', $tile[2]);
    }

    #[Test]
    public function the_attendance_rate_is_not_zero_when_no_class_has_ended(): void
    {
        $this->seat($this->classOn('2026-03-20'));

        $this->assertSame(__('widgets.insights.na'), app(OverviewService::class)->build()['headline'][4][1]);
    }

    #[Test]
    public function a_seat_in_a_class_that_has_not_ended_is_never_counted_as_missed(): void
    {
        $this->seat($this->classOn('2026-03-10'));
        $this->seat($this->classOn('2026-03-10'), AttendanceStatusEnum::ATTENDED);
        $this->seat($this->classOn('2026-03-15', '14:30:00', '15:30:00'));
        $this->seat($this->classOn('2026-03-20'));

        $this->assertSame(1, app(StatsService::class)->getOverviewStats()['missed']);
        $this->assertSame(1, $this->tile('bookings', 'unmarked'));
        $this->assertSame(0, $this->tile('bookings', 'no_show'));
    }

    /** @return array<string, array{0: string, 1: string, 2: list<string>, 3: int, 4?: string}> */
    public static function months(): array
    {
        return [
            'January looks back to December of the year before' => ['2027-01-20 12:00:00', '2026-12-05', ['2027-01-05', '2027-01-06', '2027-01-07'], 200],
            'the 31st looks back to a shorter month' => ['2026-12-31 12:00:00', '2026-11-05', ['2026-12-05', '2026-12-06'], 100],
            'only the same days of last month count' => ['2026-04-10 12:00:00', '2026-03-10', ['2026-04-02'], 0, '2026-03-11'],
            'the month starts on the studio clock' => ['2026-04-30 22:00:00', '2026-04-01', ['2026-05-01', '2026-05-01'], 100],
        ];
    }

    /** @param list<string> $thisMonth */
    #[Test]
    #[DataProvider('months')]
    public function the_missed_trend_compares_with_the_month_before(string $now, string $lastMonth, array $thisMonth, int $trend, ?string $tooLate = null): void
    {
        $this->travelTo($now);
        $this->seat($this->classOn($lastMonth));

        if ($tooLate !== null) {
            $this->seat($this->classOn($tooLate));
        }

        foreach ($thisMonth as $date) {
            $this->seat($this->classOn($date, '00:10:00', '00:40:00'));
        }

        $stats = app(StatsService::class)->getOverviewStats();

        $this->assertSame(count($thisMonth), $stats['missed']);
        $this->assertSame($trend, $stats['missed_trend']);
    }

    #[Test]
    public function the_missed_trend_says_so_when_there_is_nothing_to_compare_with(): void
    {
        $this->seat($this->classOn('2026-03-10'));

        $this->assertNull(app(StatsService::class)->getOverviewStats()['missed_trend']);
        $this->assertSame(__('widgets.headline.missed_no_trend'), app(OverviewService::class)->build()['headline'][5][2]);
    }

    #[Test]
    public function the_attendance_trend_shows_thirty_studio_days_ending_today(): void
    {
        $this->travelTo('2026-03-14 22:30:00'); // 01:30 on the 15th in the studio
        $this->seat($this->classOn('2026-03-15', '00:10:00', '01:00:00'), AttendanceStatusEnum::ATTENDED);

        $trend = app(StatsService::class)->getAttendanceTrend(30);

        $this->assertCount(30, $trend);
        $this->assertSame('2026-02-14', $trend->keys()->first());
        $this->assertSame('2026-03-15', $trend->keys()->last());
        $this->assertSame(1, (int) $trend['2026-03-15']);
    }

    // ---------------------------------------------------------------- packages

    #[Test]
    public function a_used_walk_in_and_an_overdue_package_are_not_active(): void
    {
        $this->booking(['remaining_credits' => 4]);
        $this->booking(['remaining_credits' => 3, 'expires_at' => now()->addDay()]);
        $this->booking(['total_credits' => 1, 'remaining_credits' => 0]); // a walk-in: stays ACTIVE, never expires
        $this->booking(['remaining_credits' => 2, 'expires_at' => now()->subDay()]); // nothing has expired it yet
        $this->booking(['remaining_credits' => 0, 'status' => BookingStatusEnum::EXHAUSTED]);
        $this->booking(['remaining_credits' => 1, 'status' => BookingStatusEnum::EXPIRED]);
        $this->booking(['status' => BookingStatusEnum::FROZEN]);

        $this->assertSame(2, app(BookingEloquentRepository::class)->countActive());
        $this->assertSame(2, app(UserEloquentRepository::class)->countActiveUsers());
        $this->assertSame(2, $this->tile('bookings', 'active'));
        $this->assertSame(2, $this->tile('bookings', 'exhausted'));
        $this->assertSame(2, $this->tile('bookings', 'expired'));
        $this->assertSame(7, $this->tile('bookings', 'credits'));
    }

    #[Test]
    public function one_purchase_is_one_booking_through_freeze_and_resume_and_unpaid_requests_are_none(): void
    {
        $frozen = $this->booking();
        app(BookingFreezeService::class)->freeze($frozen);
        app(BookingFreezeService::class)->unfreeze($frozen->fresh());

        foreach ([BookingStatusEnum::PENDING_PAYMENT, BookingStatusEnum::CANCELLED] as $status) {
            $this->booking(['status' => $status, 'paid_amount' => null, 'currency_id' => null])
                ->forceFill(['payment_origin' => PaymentOriginEnum::PENDING->value])->save();
        }

        $this->booking(['paid_amount' => 0])->forceFill(['payment_origin' => PaymentOriginEnum::FREE->value])->save();
        $this->booking(['status' => BookingStatusEnum::CANCELLED]); // bought, then refunded

        $this->assertSame(6, Booking::count());
        $this->assertSame(2, $this->report()['bookings']);
        $this->assertSame(2, $this->tile('bookings', 'total'));
        $this->assertSame(1, $this->tile('bookings', 'free'));
    }

    // ---------------------------------------------------------------- upcoming

    #[Test]
    public function reserved_seats_and_scheduled_sessions_are_the_upcoming_ones(): void
    {
        $this->seat($this->classOn('2026-03-10'), AttendanceStatusEnum::ATTENDED);
        $this->seat($this->classOn('2026-03-15', '14:59:00', '15:59:00'));
        $this->seat($this->classOn('2026-03-15', '15:01:00', '16:01:00'));
        $this->seat($this->classOn('2026-03-20'));
        $this->seat($this->classOn('2026-03-21'), null, BookingSessionStatusEnum::CANCELLED);
        $this->classOn('2026-03-22', more: ['status' => ClassSessionStatusEnum::CANCELLED]);

        $this->assertSame(2, $this->tile('bookings', 'reserved'));
        $this->assertSame(3, $this->tile('classes', 'scheduled'));
    }

    #[Test]
    public function full_sessions_today_follow_the_studio_clock(): void
    {
        $this->seat($this->classOn('2026-03-15', '14:00:00', '15:30:00', ['total_spots' => 1])); // started an hour ago
        $this->seat($this->classOn('2026-03-15', '16:00:00', '17:00:00', ['total_spots' => 1]));

        $this->assertSame(1, app(ClassSessionEloquentRepository::class)->countUpcomingFullSessions());
    }

    #[Test]
    public function today_is_the_studio_day_after_midnight(): void
    {
        AppNotification::factory()->create(['created_at' => '2026-03-14 20:59:59']); // 23:59:59 on the 14th
        AppNotification::factory()->create(['created_at' => '2026-03-14 21:00:00']); // midnight on the 15th
        $this->classOn('2026-03-14');
        $this->classOn('2026-03-15');
        $this->classOn('2026-03-15', '12:00:00', '13:00:00');

        $this->travelTo('2026-03-14 22:30:00');

        $this->assertSame(2, $this->tile('classes', 'today'));
        $this->assertSame(1, $this->tile('notifications', 'sent_today'));
    }

    // ---------------------------------------------------------------- rankings

    #[Test]
    public function instructors_and_categories_are_ranked_by_attended_seats(): void
    {
        $busy = $this->gymClass();
        $quiet = $this->gymClass();

        $session = $this->classOn('2026-03-10', more: ['class_id' => $busy->id]);
        foreach (range(1, 3) as $_) {
            $this->seat($session, AttendanceStatusEnum::ATTENDED);
        }
        $this->seat($session);
        $this->seat($session, AttendanceStatusEnum::ATTENDED, BookingSessionStatusEnum::CANCELLED);
        // More sessions somebody attended, but fewer people.
        $this->seat($this->classOn('2026-03-11', more: ['class_id' => $quiet->id]), AttendanceStatusEnum::ATTENDED);
        $this->seat($this->classOn('2026-03-12', more: ['class_id' => $quiet->id]), AttendanceStatusEnum::ATTENDED);

        $page = app(OverviewService::class)->build();

        $this->assertSame([[$busy->instructor->name, 3], [$quiet->instructor->name, 2]], array_values($page['instructors']));
        $this->assertSame([[$busy->category->name, 3], [$quiet->category->name, 2]], array_values($page['categories']));
    }

    #[Test]
    public function popular_classes_count_the_people_who_came_to_sessions_that_took_place(): void
    {
        $class = $this->gymClass();
        $at = fn (string $start, string $end, array $more = []): ClassSession => $this->classOn('2026-03-15', $start, $end, $more + ['class_id' => $class->id]);

        $first = $at('09:00:00', '10:00:00');
        $this->seat($first, AttendanceStatusEnum::ATTENDED);
        $this->seat($first, AttendanceStatusEnum::ATTENDED);
        $this->seat($first, AttendanceStatusEnum::ATTENDED);
        $this->seat($first);
        $this->seat($first, null, BookingSessionStatusEnum::CANCELLED);
        $at('11:00:00', '12:00:00'); // took place, nobody came
        $at('13:00:00', '14:00:00', ['status' => ClassSessionStatusEnum::CANCELLED]);
        $this->seat($at('18:00:00', '19:00:00')); // tonight
        $this->seat($this->classOn('2026-03-15', '20:00:00', '21:00:00')); // another class, nobody came yet

        $classes = $this->report()['classes'];

        $this->assertCount(1, $classes);
        $this->assertSame(3, $classes[0]['attendees']);
        $this->assertSame(2, $classes[0]['sessions']);
        $this->assertSame(1.5, $classes[0]['average']);
        $this->assertArrayNotHasKey('share', $classes[0]);
    }

    #[Test]
    public function top_merchandise_is_ranked_by_value_not_by_the_size_of_the_number(): void
    {
        [$cheap, $dear] = CenterMerchandise::factory()->count(2)->create(['stock_quantity' => 100]);
        $this->order($cheap, $this->syp, 900);  // worth 9
        $this->order($dear, $this->usd, 40);

        $sold = $this->report()['merchandise'];

        $this->assertSame([$dear->name, $cheap->name], array_column($sold, 'name'));
    }

    #[Test]
    public function an_item_paid_in_two_currencies_is_listed_once_with_its_units_once(): void
    {
        $item = CenterMerchandise::factory()->create(['stock_quantity' => 100]);
        $order = $this->order($item, $this->usd, 40, 3);
        PaymentEntry::create([
            'direction' => 'in', 'payable_type' => PaymentEntry::TYPE_MERCHANDISE_ORDER, 'payable_id' => $order->id,
            'currency_id' => $this->syp->id, 'currency_code' => 'SYP', 'decimal_places' => 0, 'amount' => 1500,
            'rate_applied' => null, 'rate_incomplete' => true, 'rate_source' => 'legacy_missing', 'is_legacy' => true,
            'occurred_at' => self::NOW,
        ]);

        $sold = $this->report()['merchandise'];

        $this->assertCount(1, $sold);
        $this->assertSame(3, $sold[0]['quantity']);
        $this->assertStringContainsString('40.00', $sold[0]['revenue']);
        $this->assertStringContainsString(' + 1,500', $sold[0]['revenue'], 'Money without a known rate is still shown.');
    }

    #[Test]
    public function a_seat_marked_in_a_class_still_ahead_is_not_attended(): void
    {
        $this->seat($this->classOn('2026-03-20'), AttendanceStatusEnum::ATTENDED);
        $this->seat($this->classOn('2026-03-10'), AttendanceStatusEnum::ATTENDED, BookingSessionStatusEnum::CANCELLED);
        $this->seat($this->classOn('2026-03-10'), AttendanceStatusEnum::ATTENDED);

        $this->assertSame(1, $this->tile('bookings', 'attended'));
        $this->assertStringContainsString('(1 attended)', $this->tile('top_performers', 'top_attendance'));
    }

    #[Test]
    public function the_states_of_the_packages_add_up_to_the_packages_sold(): void
    {
        $resumed = $this->booking();
        app(BookingFreezeService::class)->freeze($resumed);
        app(BookingFreezeService::class)->unfreeze($resumed->fresh());
        app(BookingFreezeService::class)->freeze($this->booking());
        $this->booking(['remaining_credits' => 0]);
        $this->booking(['expires_at' => now()->subDay()]);
        $this->booking(['status' => BookingStatusEnum::CANCELLED]);
        $this->booking(['status' => BookingStatusEnum::CANCELLED, 'paid_amount' => null])->forceFill(['payment_origin' => PaymentOriginEnum::PENDING->value])->save();
        $this->booking(['paid_amount' => null, 'currency_id' => null]); // a gift from before gifts were marked

        $states = array_map(fn (string $state): int => $this->tile('bookings', $state), ['active', 'exhausted', 'expired', 'frozen', 'cancelled']);

        $this->assertSame([1, 1, 1, 1, 1], $states);
        $this->assertSame(array_sum($states), $this->tile('bookings', 'total'));
        $this->assertSame(1, $this->tile('bookings', 'free'));
    }

    #[Test]
    public function money_in_a_currency_that_was_switched_off_stays_in_the_report(): void
    {
        $this->booking(['currency_id' => $this->syp->id, 'paid_amount' => 5000, 'purchased_at' => self::NOW]);
        $this->syp->update(['is_active' => false]);

        $row = $this->report()['summary']->firstWhere('currencyCode', 'SYP');

        $this->assertSame(5000, $row?->totalRevenue);
        $this->assertNull($this->report('2026-03-14')['summary']->firstWhere('currencyCode', 'SYP'), 'Not listed where it has nothing to show.');
    }

    #[Test]
    public function todays_revenue_in_the_sidebar_adds_all_currencies(): void
    {
        $this->booking(['currency_id' => $this->usd->id, 'paid_amount' => 40, 'purchased_at' => self::NOW]);
        $sale = $this->booking(['purchased_at' => self::NOW, 'paid_amount' => null, 'currency_id' => null]);
        PaymentEntry::create([
            'direction' => 'in', 'payable_type' => PaymentEntry::TYPE_BOOKING, 'payable_id' => $sale->id,
            'currency_id' => $this->syp->id, 'currency_code' => 'SYP', 'decimal_places' => 0, 'amount' => 6000,
            'rate_applied' => '100', 'rate_source' => 'system', 'occurred_at' => self::NOW,
        ]);

        $this->assertStringStartsWith('100.00', app(BusinessReportService::class)->todayBadge());
    }

    // ------------------------------------------------------------------- pages

    #[Test]
    public function the_pages_do_not_present_unmarked_seats_as_no_shows(): void
    {
        $this->actingAs(User::factory()->mainAdmin()->create());
        $this->seat($this->classOn('2026-03-10'));

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $this->get('/admin/operations/insights/overview')->assertOk()
                ->assertSee(__('widgets.bookings.missed'))
                ->assertSee(__('widgets.bookings.unmarked_desc'))
                ->assertSee(__('widgets.headline.attendance_rate_desc', ['attended' => 0, 'missed' => 0, 'unmarked' => 1]))
                ->assertDontSee('widgets.');
        }

        $this->get('/admin/operations/insights/report?period=daily')->assertOk();
    }
}
