<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Enums\PackageTypeEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Models\User;
use App\Support\Time\StudioTime;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whether paying clients come, stay and get what they paid for. Every day here is a studio day, and only
 * paid packages count (Booking::paid()). Definitions: docs/features/statistics.md.
 */
final class BusinessHealthService
{
    /**
     * Clients who came on a paid package in the last seven studio days, today included, and in the seven before.
     *
     * @return array{current: int, previous: int}
     */
    public function paidVisits(): array
    {
        $today = StudioTime::now();
        $between = fn (CarbonImmutable $from, CarbonImmutable $to): int => BookingSession::query()
            ->attended()
            ->whereHas('booking', fn (Builder $booking) => $booking->paid()->whereHas('user', fn (Builder $user) => $user->withTrashed()->customers()))
            ->whereHas('classSession', fn (Builder $session) => $session->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->count();

        return [
            'current' => $between($today->subDays(6), $today),
            'previous' => $between($today->subDays(13), $today->subDays(7)),
        ];
    }

    /**
     * Reserved seats against the places offered, in classes that ended in the last $days studio days, per start time.
     *
     * @return Collection<int, object{start_time: string, sessions: int, spots: int, seats: int, overbooked: int}>
     */
    public function seatsByStartTime(int $days = 30): Collection
    {
        return ClassSession::query()
            ->ended()
            ->where('status', '!=', ClassSessionStatusEnum::CANCELLED)
            ->where('date', '>=', StudioTime::now()->subDays($days - 1)->toDateString())
            ->withCount(['bookingSessions as seats' => fn (Builder $seats) => $seats->where('status', BookingSessionStatusEnum::RESERVED)])
            ->get(['id', 'start_time', 'total_spots'])
            ->groupBy(fn (ClassSession $session): string => substr((string) $session->start_time, 0, 5))
            ->map(fn (Collection $sessions, string $start): object => (object) [
                'start_time' => $start,
                'sessions' => $sessions->count(),
                'spots' => (int) $sessions->sum('total_spots'),
                'seats' => (int) $sessions->sum('seats'),
                'overbooked' => $sessions->filter(fn (ClassSession $session): bool => $session->seats > $session->total_spots)->count(),
            ])
            ->values();
    }

    /**
     * Of the clients whose package ended 31 to 60 days ago, those who bought another one no later than 30 days after.
     * Walk-ins are single visits, not packages that can be renewed.
     *
     * @return array{ended: int, renewed: int}
     */
    public function renewals(): array
    {
        $today = StudioTime::now();
        $from = $today->subDays(60)->toDateString();
        $to = $today->subDays(31)->toDateString();

        $packages = fn (): Builder => Booking::query()
            ->purchases()
            ->paid()
            ->whereHas('package', fn (Builder $package) => $package->withTrashed()->where('type', '!=', PackageTypeEnum::WALK_IN))
            ->whereHas('user', fn (Builder $user) => $user->withTrashed()->customers());

        // A resumed package is the end of the purchase it continues.
        $ended = Booking::query()
            ->paid()
            ->whereDoesntHave('resumeBookings')
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->effectiveStatus(BookingStatusEnum::EXHAUSTED))
                ->orWhere(fn (Builder $query) => $query->effectiveStatus(BookingStatusEnum::EXPIRED)))
            ->whereHas('package', fn (Builder $package) => $package->withTrashed()->where('type', '!=', PackageTypeEnum::WALK_IN))
            ->whereHas('user', fn (Builder $user) => $user->withTrashed()->customers())
            ->addSelect(['last_class' => ClassSession::withTrashed()
                ->selectRaw('MAX(class_sessions.date)')
                ->join('booking_sessions as used', 'used.class_session_id', '=', 'class_sessions.id')
                ->whereColumn('used.booking_id', 'bookings.id')
                ->where('used.status', BookingSessionStatusEnum::RESERVED->value)])
            ->get()
            ->map(function (Booking $booking): array {
                $expired = $booking->expires_at === null ? null : StudioTime::local($booking->expires_at)->toDateString();
                $last = $booking->remaining_credits <= 0 && $booking->last_class !== null ? substr((string) $booking->last_class, 0, 10) : null;

                return ['user' => (int) $booking->user_id, 'bought' => $booking->purchased_at, 'on' => $last === null || ($expired !== null && $expired < $last) ? $expired : $last];
            })
            ->filter(fn (array $end): bool => $end['on'] !== null && $end['on'] >= $from && $end['on'] <= $to);

        $purchases = $packages()->whereIn('user_id', $ended->pluck('user')->unique())->get(['id', 'user_id', 'purchased_at'])->groupBy('user_id');

        $renewed = $ended->filter(fn (array $end): bool => ($purchases[$end['user']] ?? collect())->contains(
            fn (Booking $next): bool => $next->purchased_at->gt($end['bought'])
                && StudioTime::local($next->purchased_at)->toDateString() <= CarbonImmutable::parse($end['on'])->addDays(30)->toDateString(),
        ));

        return ['ended' => $ended->pluck('user')->unique()->count(), 'renewed' => $renewed->pluck('user')->unique()->count()];
    }

    /**
     * Classes already paid for and not given yet: credits left on running and frozen packages, and seats reserved ahead.
     * Valued in the base currency at the price each package was sold for; packages without a known price are only counted.
     *
     * @return array{sessions: int, value: int, unpriced: int}
     */
    public function owed(): array
    {
        $ahead = fn (Builder $seats) => $seats
            ->where('booking_sessions.status', BookingSessionStatusEnum::RESERVED)
            ->whereHas('classSession', fn (Builder $session) => $session->notStarted());

        $sessions = 0;
        $unpriced = 0;
        $value = BigRational::zero();

        Booking::query()
            ->paid()
            ->whereNotIn('status', [BookingStatusEnum::CANCELLED, BookingStatusEnum::PENDING_PAYMENT])
            ->withCount(['bookingSessions as ahead_count' => $ahead])
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->effectiveStatus(BookingStatusEnum::ACTIVE))
                ->orWhere('status', BookingStatusEnum::FROZEN)
                ->orWhereHas('bookingSessions', $ahead))
            ->chunkById(500, function (Collection $bookings) use (&$sessions, &$unpriced, &$value): void {
                foreach ($bookings as $booking) {
                    $usable = $booking->isFrozen() || ! $booking->isExpired() ? max(0, (int) $booking->remaining_credits) : 0;
                    $left = $usable + (int) $booking->ahead_count;
                    $root = $booking;

                    // A resumed package holds only what was left, but carries the price of the whole purchase.
                    while ($root->parent_booking_id !== null && ($parent = Booking::withTrashed()->find($root->parent_booking_id)) !== null) {
                        $root = $parent;
                    }

                    $sessions += $left;

                    if ($booking->price_base_amount === null || $root->total_credits <= 0) {
                        $unpriced += $left;
                    } else {
                        $value = $value->plus(BigRational::of($booking->price_base_amount)->multipliedBy($left)->dividedBy($root->total_credits));
                    }
                }
            });

        return ['sessions' => $sessions, 'value' => $value->toScale(0, RoundingMode::HalfUp)->toInt(), 'unpriced' => $unpriced];
    }

    /** @return array{packages: int, sessions: int} running packages with unused sessions that end within $days days */
    public function expiring(int $days = 14): array
    {
        $bookings = Booking::query()->paid()->effectiveStatus(BookingStatusEnum::ACTIVE)
            ->where('expires_at', '<=', StudioTime::now()->addDays($days)->endOfDay()->utc());

        return ['packages' => (clone $bookings)->count(), 'sessions' => (int) $bookings->sum('remaining_credits')];
    }

    /** Sessions paid for and never used, on packages that ended in the last $days days. */
    public function lost(int $days = 30): int
    {
        return (int) Booking::query()->paid()->effectiveStatus(BookingStatusEnum::EXPIRED)
            ->where('expires_at', '>=', StudioTime::now()->subDays($days - 1)->startOfDay()->utc())
            ->sum('remaining_credits');
    }

    /**
     * Clients given the sign-up package in the last $days days, and those of them who then paid for one.
     *
     * @return array{given: int, bought: int}
     */
    public function trials(int $days = 90): array
    {
        $since = StudioTime::now()->subDays($days - 1)->startOfDay()->utc();
        $clients = fn (): Builder => User::query()->customers()->whereHas('bookings', fn (Builder $gift) => $gift->signupGift()->where('purchased_at', '>=', $since));

        return [
            'given' => $clients()->count(),
            'bought' => $clients()->whereHas('bookings', fn (Builder $booking) => $booking->paid()->where('purchased_at', '>=', $since))->count(),
        ];
    }
}
