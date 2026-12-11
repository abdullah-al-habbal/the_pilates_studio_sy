<?php

declare(strict_types=1);

namespace Tests\Feature\Waitlist;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\WeekdayEnum;
use App\Models\AppSetting;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Instructor;
use App\Models\Package;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\Time\StudioTime;
use Carbon\CarbonImmutable;

/**
 * Shared builders for the waitlist tests.
 */
trait WaitlistFixtures
{
    protected function setting(string $key, string $value): void
    {
        AppSetting::query()->where('key', $key)->update(['value' => $value]);
    }

    /**
     * A session starting at the given studio instant (default: a week from now).
     */
    protected function classSessionAt(int $spots = 1, ?CarbonImmutable $startsAt = null, array $classAttributes = []): ClassSession
    {
        $startsAt ??= StudioTime::now()->addWeek()->setTime(16, 0);
        $endsAt = $startsAt->addHour();

        $class = Classes::withoutEvents(fn () => Classes::factory()
            ->onWeekdays([WeekdayEnum::SUNDAY])
            ->create([
                'instructor_id' => Instructor::factory()->create()->id,
                'class_category_id' => ClassCategory::factory()->create()->id,
                'total_spots' => $spots,
            ] + $classAttributes));

        return ClassSession::factory()->create([
            'class_id' => $class->id,
            'date' => $startsAt->format('Y-m-d'),
            'start_time' => $startsAt->format('H:i:s'),
            // Keep the end on the same date so a class near midnight is not read as already over.
            'end_time' => $endsAt->isSameDay($startsAt) ? $endsAt->format('H:i:s') : '23:59:59',
            'total_spots' => $spots,
        ]);
    }

    protected function client(int $credits = 4, array $bookingAttributes = []): User
    {
        $user = User::factory()->create();

        if ($credits > 0) {
            Booking::factory()->create(array_merge([
                'user_id' => $user->id,
                'package_id' => Package::factory()->create(['total_credits' => 8])->id,
                'total_credits' => $credits,
                'remaining_credits' => $credits,
                'status' => BookingStatusEnum::ACTIVE->value,
                'expires_at' => now()->addYear(),
            ], $bookingAttributes));
        }

        return $user;
    }

    protected function reserve(ClassSession $session, ?User $user = null): BookingSession
    {
        $user ??= $this->client();
        $booking = $user->activeCreditBooking()->firstOrFail();

        return BookingSession::factory()->create([
            'booking_id' => $booking->id,
            'class_session_id' => $session->id,
            'status' => BookingSessionStatusEnum::RESERVED->value,
        ]);
    }

    /** A full session: every spot reserved by a different client. */
    protected function fullSession(int $spots = 1, ?CarbonImmutable $startsAt = null): ClassSession
    {
        $session = $this->classSessionAt($spots, $startsAt);

        for ($i = 0; $i < $spots; $i++) {
            $this->reserve($session);
        }

        return $session;
    }

    protected function waiting(ClassSession $session, ?User $user = null, array $attributes = []): WaitlistEntry
    {
        static $tick = 0;

        // In the past, so clients who join through the API later queue behind these.
        return WaitlistEntry::factory()->create(array_merge([
            'class_session_id' => $session->id,
            'user_id' => ($user ?? $this->client())->id,
            'joined_at' => now()->subHour()->addSeconds(++$tick),
        ], $attributes));
    }
}
