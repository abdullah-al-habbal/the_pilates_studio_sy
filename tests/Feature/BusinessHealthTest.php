<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AttendanceStatusEnum;
use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\Finance\PaymentOriginEnum;
use App\Enums\PackageTypeEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Currency;
use App\Models\Instructor;
use App\Models\Package;
use App\Models\User;
use App\Services\Booking\BookingFreezeService;
use App\Services\Dashboard\BusinessHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Every expected figure is worked out by hand from the rows the test creates. */
final class BusinessHealthTest extends TestCase
{
    use RefreshDatabase;

    private int $currencyId;

    private Package $package;

    private Classes $class;

    private BusinessHealthService $health;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-03-15 12:00:00'); // 15:00 in the studio
        $this->currencyId = Currency::factory()->create(['code' => config('currency.base_currency'), 'exchange_rate' => 1])->id;
        $this->package = Package::factory()->create(['total_credits' => 10, 'validity_days' => null, 'type' => PackageTypeEnum::STANDARD]);
        $this->class = Classes::withoutEvents(fn (): Classes => Classes::factory()->create([
            'instructor_id' => Instructor::factory(), 'class_category_id' => ClassCategory::factory(),
        ]));
        $this->health = app(BusinessHealthService::class);
    }

    private function booking(array $more = []): Booking
    {
        $booking = Booking::factory()->create(array_diff_key($more, ['price_base_amount' => 1]) + [
            'user_id' => User::factory(), 'package_id' => $this->package->id, 'total_credits' => 10, 'remaining_credits' => 5,
            'expires_at' => null, 'currency_id' => $this->currencyId, 'paid_amount' => 100,
        ]);
        $booking->forceFill(['price_base_amount' => $more['price_base_amount'] ?? 100, 'payment_origin' => PaymentOriginEnum::PAID->value])->save();

        return $booking;
    }

    private function gift(array $more = []): Booking
    {
        $booking = Booking::factory()->create($more + [
            'user_id' => User::factory(), 'package_id' => $this->package->id, 'total_credits' => 10, 'remaining_credits' => 10,
            'expires_at' => null, 'currency_id' => null, 'paid_amount' => null, 'created_by' => null,
        ]);
        $booking->forceFill(['payment_origin' => PaymentOriginEnum::FREE->value])->save();

        return $booking;
    }

    private function seat(Booking $booking, string $date, ?AttendanceStatusEnum $attendance = null, string $start = '10:00:00', int $spots = 10): BookingSession
    {
        $session = ClassSession::query()->where('class_id', $this->class->id)->whereDate('date', $date)->where('start_time', $start)->first()
            ?? ClassSession::factory()->create([
                'class_id' => $this->class->id, 'date' => $date, 'start_time' => $start, 'end_time' => substr($start, 0, 2) . ':50:00', 'total_spots' => $spots,
            ]);

        return BookingSession::factory()->create([
            'booking_id' => $booking->id, 'class_session_id' => $session->id, 'status' => BookingSessionStatusEnum::RESERVED,
        ] + ($attendance === null ? [] : ['attendance_status' => $attendance]));
    }

    #[Test]
    public function paid_visits_are_clients_who_came_on_a_paid_package_this_week_and_the_week_before(): void
    {
        $came = AttendanceStatusEnum::ATTENDED;
        $this->seat($this->booking(), '2026-03-15', $came);
        $this->seat($this->booking(), '2026-03-09', $came); // first of the seven days
        $this->seat($this->booking(), '2026-03-08', $came); // the week before
        $this->seat($this->booking(), '2026-03-02', $came);
        $this->seat($this->booking(), '2026-03-01', $came); // neither
        $this->seat($this->booking(), '2026-03-12'); // never marked
        $this->seat($this->gift(), '2026-03-12', $came);
        $this->seat($this->booking(['user_id' => User::factory()->admin()]), '2026-03-12', $came);
        $this->seat($this->booking(), '2026-03-16', $came); // ahead

        $this->assertSame(['current' => 2, 'previous' => 2], $this->health->paidVisits());
    }

    #[Test]
    public function the_fill_rate_divides_reserved_seats_by_the_places_offered_at_each_start_time(): void
    {
        $this->seat($this->booking(), '2026-03-10', start: '09:00:00', spots: 2);
        $this->seat($this->booking(), '2026-03-10', start: '09:00:00');
        $this->seat($this->booking(), '2026-03-10', start: '09:00:00'); // one more than fits
        $this->seat($this->booking(), '2026-03-11', start: '17:00:00', spots: 8)->update(['status' => BookingSessionStatusEnum::CANCELLED]);
        $this->seat($this->booking(), '2026-03-20', start: '17:00:00');
        $this->seat($this->booking(), '2026-02-13', start: '17:00:00');

        $times = $this->health->seatsByStartTime()->keyBy('start_time');

        $this->assertSame(['09:00', '17:00'], $times->keys()->sort()->values()->all());
        $this->assertSame([3, 2, 1, 1], [$times['09:00']->seats, $times['09:00']->spots, $times['09:00']->sessions, $times['09:00']->overbooked]);
        $this->assertSame([0, 8, 1, 0], [$times['17:00']->seats, $times['17:00']->spots, $times['17:00']->sessions, $times['17:00']->overbooked]);
    }

    #[Test]
    public function a_renewal_is_a_paid_package_bought_no_later_than_thirty_days_after_the_last_one_ended(): void
    {
        $ended = fn (string $on): Booking => $this->booking(['purchased_at' => '2025-12-20 10:00:00', 'expires_at' => "{$on} 20:59:59", 'status' => BookingStatusEnum::EXPIRED]);
        $next = fn (Booking $old, string $on) => $this->booking(['user_id' => $old->user_id, 'purchased_at' => "{$on} 10:00:00"]);

        $next($ended('2026-01-20'), '2026-02-19'); // the thirtieth day
        $next($ended('2026-01-20'), '2026-02-20'); // a day too late
        $next($ended('2026-01-20'), '2026-01-15'); // before the old one ended
        $gifted = $ended('2026-01-20');
        $this->gift(['user_id' => $gifted->user_id, 'purchased_at' => '2026-01-25 10:00:00']);
        $ended('2026-02-13'); // its thirty days are not over
        $ended('2026-01-13'); // too long ago

        // Used up: it ended with its last class, whatever its expiry says.
        $used = $this->booking(['purchased_at' => '2025-12-20 10:00:00', 'remaining_credits' => 0, 'expires_at' => '2026-06-01 20:59:59']);
        $this->seat($used, '2026-01-25');

        $this->assertSame(['ended' => 5, 'renewed' => 2], $this->health->renewals());
    }

    #[Test]
    public function owed_sessions_are_valued_at_the_price_of_the_purchase_even_after_a_freeze(): void
    {
        $this->booking(['remaining_credits' => 4]); // 4 × 10
        $ahead = $this->booking(['remaining_credits' => 0, 'price_base_amount' => 50]); // 1 × 5
        $this->seat($ahead, '2026-03-20');
        $this->seat($ahead, '2026-03-10', AttendanceStatusEnum::ATTENDED);
        $resumed = $this->booking(['remaining_credits' => 3]); // 3 × 10, not 3 × 100 / 3
        app(BookingFreezeService::class)->freeze($resumed);
        app(BookingFreezeService::class)->unfreeze($resumed->fresh());
        app(BookingFreezeService::class)->freeze($this->booking(['remaining_credits' => 2])); // 2 × 10
        $this->booking(['remaining_credits' => 6])->forceFill(['price_base_amount' => null])->save();
        $this->booking(['expires_at' => now()->subDay()]);
        $this->booking(['status' => BookingStatusEnum::CANCELLED]);
        $this->gift();

        $this->assertSame(['sessions' => 16, 'value' => 95, 'unpriced' => 6], $this->health->owed());
    }

    #[Test]
    public function sessions_about_to_be_lost_and_already_lost_are_those_of_paid_packages(): void
    {
        $this->booking(['remaining_credits' => 3, 'expires_at' => now()->addDays(10)]);
        $this->booking(['remaining_credits' => 2, 'expires_at' => now()->addDays(20)]);
        $this->booking(['remaining_credits' => 4, 'expires_at' => now()->subDays(5)]);
        $this->booking(['remaining_credits' => 7, 'expires_at' => now()->subDays(40)]);
        $this->gift(['expires_at' => now()->addDays(3)]);
        $this->gift(['expires_at' => now()->subDays(3)]);

        $this->assertSame(['packages' => 1, 'sessions' => 3], $this->health->expiring());
        $this->assertSame(4, $this->health->lost());
    }

    #[Test]
    public function trials_are_clients_given_the_sign_up_package_and_those_who_then_paid(): void
    {
        $this->gift(['purchased_at' => '2026-03-01 10:00:00']);
        $bought = $this->gift(['purchased_at' => '2026-02-01 10:00:00', 'status' => BookingStatusEnum::EXPIRED]);
        $this->booking(['user_id' => $bought->user_id, 'purchased_at' => '2026-02-10 10:00:00']);
        $this->gift(['purchased_at' => '2025-11-01 10:00:00']);
        $this->gift(['created_by' => User::factory()->admin()]); // given by staff

        $this->assertSame(['given' => 2, 'bought' => 1], $this->health->trials());
    }
}
