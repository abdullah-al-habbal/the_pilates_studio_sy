<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\BookingSessionStatusEnum;
use App\Enums\BookingStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Models\AppNotification;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassCategory;
use App\Models\Classes;
use App\Models\ClassSession;
use App\Models\Instructor;
use App\Models\Language;
use App\Models\Package;
use App\Models\User;
use App\Services\Currency\CurrencyService;
use App\Support\Time\StudioTime;
use Illuminate\Support\Carbon;

/** The figures of the overview tab. Each tile is [label, value, note]. */
final class OverviewService
{
    public function __construct(
        private readonly StatsService $stats,
        private readonly BusinessHealthService $health,
        private readonly CurrencyService $currencies,
    ) {}

    /** @return array<string, mixed> */
    public function build(): array
    {
        return [
            'headline' => $this->headline(),
            'trend' => $this->stats->getAttendanceTrend(30)->all(),
            'categories' => $this->stats->getTopCategories(5)->map(fn ($category): array => [(string) $category->name, (int) $category->attended_count])->all(),
            'instructors' => $this->stats->getTopInstructors(5)->map(fn ($instructor): array => [(string) $instructor->name, (int) $instructor->attended_count])->all(),
            'groups' => [
                __('widgets.health.heading') => $this->health(),
                __('widgets.users.heading') => $this->users(),
                __('widgets.bookings.heading') => $this->bookings(),
                __('widgets.classes.heading') => $this->classes(),
                __('widgets.notifications.heading') => $this->notifications(),
                __('widgets.insights.heading') => $this->insights(),
                __('widgets.language.heading') => $this->languages(),
                __('widgets.top_performers.heading') => $this->topPerformers(),
            ],
        ];
    }

    private function headline(): array
    {
        $data = $this->stats->getOverviewStats();
        $label = fn (string $key, array $replace = []): string => __("dashboard.widgets.stats_overview.{$key}", $replace);
        $note = fn (string $key, array $replace = []): string => __("widgets.headline.{$key}", $replace);
        $attendance = $data['attendance'];
        $trend = $data['missed_trend'];

        return [
            [$label('active_users'), number_format($data['total_active_users']), $label('active_users_description')],
            [$label('active_bookings'), number_format($data['active_bookings']), $label('active_bookings_description')],
            [$label('credits_sold'), number_format($data['total_credits_sold']), $label('credits_sold_description')],
            [$label('credits_consumed'), number_format($data['credits_consumed']), $note('credits_consumed_desc', [
                'percentage' => $this->percent($data['credits_consumed'], $data['total_credits_sold']), 'ahead' => $data['credits_ahead'],
            ])],
            [$label('attendance_rate'), $this->percent($attendance['attended'], $attendance['attended'] + $attendance['missed']), $note('attendance_rate_desc', $attendance)],
            [__('widgets.bookings.missed'), (string) $data['missed'], $trend === null
                ? $note('missed_no_trend')
                : $note('missed_trend', ['trend' => ($trend > 0 ? '+' : '') . $trend])],
            [$label('upcoming_full_sessions'), (string) $data['upcoming_full_sessions'], $label('upcoming_full_sessions_description')],
        ];
    }

    /** What the owner decides with: do paying clients come, stay, and get what they paid for. */
    private function health(): array
    {
        $visits = $this->health->paidVisits();
        $times = $this->health->seatsByStartTime();
        $renewals = $this->health->renewals();
        $owed = $this->health->owed();
        $expiring = $this->health->expiring();
        $trials = $this->health->trials();
        $base = $this->currencies->getBaseCurrency();
        $tile = fn (string $key, string $value, array $replace = []): array => [__("widgets.health.{$key}"), $value, __("widgets.health.{$key}_desc", $replace)];

        return [
            $tile('visits', number_format($visits['current']), $visits),
            $tile('renewal', $this->percent($renewals['renewed'], $renewals['ended']), $renewals),
            $tile('fill', $this->percent($times->sum('seats'), $times->sum('spots')), [
                'seats' => $times->sum('seats'), 'spots' => $times->sum('spots'), 'overbooked' => $times->sum('overbooked'),
            ]),
            $tile('owed', number_format($owed['sessions']), [
                'value' => number_format($owed['value'], $base->decimal_places) . ' ' . $base->symbol, 'unpriced' => $owed['unpriced'],
            ]),
            $tile('expiring', number_format($expiring['packages']), $expiring),
            $tile('lost', number_format($this->health->lost())),
            $tile('trials', $this->percent($trials['bought'], $trials['given']), $trials),
        ];
    }

    private function percent(int $part, int $whole): string
    {
        return $whole > 0 ? round($part / $whole * 100) . '%' : __('widgets.insights.na');
    }

    private function tile(string $group, string $key, int|float|string $value, bool $described = false): array
    {
        return [__("widgets.{$group}.{$key}"), $value, $described ? __("widgets.{$group}.{$key}_desc") : null];
    }

    private function users(): array
    {
        $clients = fn () => User::query()->customers();

        return [
            $this->tile('users', 'total', $clients()->count()),
            $this->tile('users', 'active', $clients()->whereNull('deactivated_at')->count(), true),
            $this->tile('users', 'deactivated', $clients()->whereNotNull('deactivated_at')->count(), true),
            $this->tile('users', 'unverified', $clients()->whereNull('email_verified_at')->count(), true),
            $this->tile('users', 'deleted', $clients()->onlyTrashed()->count(), true),
        ];
    }

    private function bookings(): array
    {
        // The last link of a freeze and resume chain says how its purchase stands, so the five states add up to the total.
        $of = fn (BookingStatusEnum $status): int => Booking::query()->paid()->whereDoesntHave('resumeBookings')->effectiveStatus($status)->count();
        $reserved = fn () => BookingSession::where('status', BookingSessionStatusEnum::RESERVED->value);

        return [
            $this->tile('bookings', 'total', Booking::query()->purchases()->paid()->count(), true),
            $this->tile('bookings', 'active', $of(BookingStatusEnum::ACTIVE), true),
            $this->tile('bookings', 'exhausted', $of(BookingStatusEnum::EXHAUSTED), true),
            $this->tile('bookings', 'expired', $of(BookingStatusEnum::EXPIRED), true),
            $this->tile('bookings', 'frozen', $of(BookingStatusEnum::FROZEN), true),
            $this->tile('bookings', 'cancelled', $of(BookingStatusEnum::CANCELLED), true),
            $this->tile('bookings', 'free', Booking::query()->purchases()->unpaid()->count(), true),
            $this->tile('bookings', 'credits', (int) Booking::query()->paid()->effectiveStatus(BookingStatusEnum::ACTIVE)->sum('remaining_credits'), true),
            $this->tile('bookings', 'reserved', $reserved()->whereHas('classSession', fn ($session) => $session->notStarted())->count(), true),
            $this->tile('bookings', 'attended', BookingSession::query()->attended()->count(), true),
            $this->tile('bookings', 'no_show', BookingSession::query()->markedMissed()->count(), true),
            $this->tile('bookings', 'late_cancelled', $reserved()->where('cancellation_type', BookingSession::LATE_CANCELLATION)->count(), true),
            $this->tile('bookings', 'unmarked', BookingSession::query()->unmarked()->count(), true),
            $this->tile('bookings', 'cancelled_sessions', BookingSession::where('status', BookingSessionStatusEnum::CANCELLED->value)->count(), true),
        ];
    }

    private function classes(): array
    {
        $of = fn (ClassStatusEnum $status): int => Classes::where('status', $status->value)->count();
        $sessions = fn (ClassSessionStatusEnum $status) => ClassSession::where('status', $status->value);

        return [
            $this->tile('classes', 'total', Classes::count()),
            $this->tile('classes', 'active', $of(ClassStatusEnum::ACTIVE), true),
            $this->tile('classes', 'inactive', $of(ClassStatusEnum::INACTIVE)),
            $this->tile('classes', 'today', $sessions(ClassSessionStatusEnum::SCHEDULED)->whereDate('date', StudioTime::now()->toDateString())->count(), true),
            $this->tile('classes', 'scheduled', $sessions(ClassSessionStatusEnum::SCHEDULED)->notStarted()->count(), true),
            // Nothing sets the stored status when a class is over: the clock says it.
            $this->tile('classes', 'completed', ClassSession::query()->ended()->where('status', '!=', ClassSessionStatusEnum::CANCELLED)->count(), true),
            $this->tile('classes', 'cancelled', $sessions(ClassSessionStatusEnum::CANCELLED)->count()),
            $this->tile('classes', 'instructors', Instructor::count()),
            $this->tile('classes', 'categories', ClassCategory::count()),
        ];
    }

    private function notifications(): array
    {
        $sent = fn () => AppNotification::query()->whereHas('user', fn ($user) => $user->withTrashed()->customers());
        $total = $sent()->count();
        $read = $sent()->whereNotNull('read_at')->count();

        return [
            $this->tile('notifications', 'total', $total),
            $this->tile('notifications', 'unread', $total - $read, true),
            $this->tile('notifications', 'read', $read, true),
            $this->tile('notifications', 'read_rate', $this->percent($read, $total), true),
            $this->tile('notifications', 'sent_today', $sent()->where('created_at', '>=', StudioTime::now()->startOfDay()->utc())->count()),
        ];
    }

    private function insights(): array
    {
        $label = fn (string $key, array $replace = []): string => __("widgets.insights.{$key}", $replace);
        $na = $label('na');

        $clients = User::query()->customers()->count();
        $reachable = User::query()->customers()->whereHas('settings', fn ($settings) => $settings
            ->where('allow_notifications', true)->whereNotNull('fcm_token')->where('fcm_token', '!=', ''))->count();
        $package = Package::withTrashed()->withCount(['bookings' => fn ($bookings) => $bookings->purchases()->paid()])->orderByDesc('bookings_count')->first();
        $times = $this->health->seatsByStartTime()->filter(fn (object $time): bool => $time->spots > 0)->sortByDesc(fn (object $time): float => $time->seats / $time->spots);
        // Isolated left to right, or Arabic pages would scramble the time and the percentage.
        $at = fn (?object $time): string => $time === null ? $na : "\u{2066}" . Carbon::parse($time->start_time)->format('g:i A') . ' (' . $this->percent($time->seats, $time->spots) . ")\u{2069}";
        $of = fn (?object $time): string => $time === null ? $label('no_classes') : $label('start_time_desc', ['seats' => $time->seats, 'spots' => $time->spots, 'sessions' => $time->sessions]);

        return [
            [$label('notifications_optin'), $this->percent($reachable, $clients), $label('notifications_optin_desc', ['enabled' => $reachable, 'total' => $clients])],
            [$label('most_booked_package'), $package?->bookings_count ? $package->getTranslation('name', app()->getLocale()) . " ({$package->bookings_count}×)" : $na, $label('most_booked_package_desc')],
            [$label('fullest_time'), $at($times->first()), $of($times->first())],
            ...($times->count() > 1 ? [[$label('emptiest_time'), $at($times->last()), $of($times->last())]] : []),
        ];
    }

    private function languages(): array
    {
        $total = User::query()->customers()->count();
        $clients = fn ($settings) => $settings->whereHas('user', fn ($user) => $user->customers());

        return Language::where('is_active', true)->withCount(['userSettings' => $clients])->orderByDesc('user_settings_count')->get()
            ->map(fn (Language $language): array => [
                $language->name,
                $this->percent((int) $language->user_settings_count, $total),
                __('widgets.language.users_count', ['count' => $language->user_settings_count, 'total' => $total]),
            ])
            ->all();
    }

    /** All time. Instructors and categories have a ranking of their own above. */
    private function topPerformers(): array
    {
        $label = fn (string $key, array $replace = []): string => __("widgets.top_performers.{$key}", $replace);
        $with = fn (?string $name, string $suffix, int $count): string => $name === null || $count === 0
            ? $label('na')
            : $name . ' (' . $label($suffix, ['count' => $count]) . ')';

        $class = Classes::withTrashed()->withCount(['bookingSessions as attended_count' => fn ($seats) => $seats->attended()])->orderByDesc('attended_count')->first();
        $title = $class === null ? null : $class->getTranslation('title', app()->getLocale()) . ($class->start_time ? ' · ' . Carbon::parse($class->start_time)->format('g:i A') : '');
        $buyer = User::query()->customers()->withCount(['bookings' => fn ($bookings) => $bookings->purchases()->paid()])->orderByDesc('bookings_count')->first();
        $regular = User::query()->customers()->withCount(['bookingSessions as attended_count' => fn ($seats) => $seats->attended()])->orderByDesc('attended_count')->first();

        return [
            [$label('top_attendance'), $with($title, 'attended_suffix', (int) $class?->attended_count), $label('top_attendance_desc')],
            [$label('most_packages'), $with($buyer?->fullname, 'packages_suffix', (int) $buyer?->bookings_count), $label('most_packages_desc')],
            [$label('most_active'), $with($regular?->fullname, 'attended_suffix', (int) $regular?->attended_count), $label('most_active_desc')],
        ];
    }
}
