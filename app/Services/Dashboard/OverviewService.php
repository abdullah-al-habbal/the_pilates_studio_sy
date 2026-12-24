<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\AttendanceStatusEnum;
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
use App\Models\RecurrencePattern;
use App\Models\User;
use App\Models\UserSetting;
use App\Support\Time\StudioTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** The figures of the overview tab. Each tile is [label, value, note]. */
final class OverviewService
{
    public function __construct(private readonly StatsService $stats) {}

    /** @return array<string, mixed> */
    public function build(): array
    {
        return [
            'headline' => $this->headline(),
            'trend' => $this->stats->getAttendanceTrend(30)->all(),
            'categories' => $this->stats->getTopCategories(5)->map(fn ($category): array => [(string) $category->name, (int) $category->attended_count])->all(),
            'instructors' => $this->stats->getTopInstructors(5)->map(fn ($instructor): array => [(string) $instructor->name, (int) $instructor->attended_count])->all(),
            'groups' => [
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
        $attendance = $data['attendance'];
        $rate = $attendance['reserved'] > 0 ? round(($attendance['attended'] / $attendance['reserved']) * 100) . '%' : __('widgets.insights.na');
        $trend = $data['missed_trend'];
        $used = $data['total_credits_sold'] > 0 ? round(($data['credits_consumed'] / $data['total_credits_sold']) * 100) : 0;

        return [
            [$label('active_users'), number_format($data['total_active_users']), $label('active_users_description')],
            [$label('active_bookings'), number_format($data['active_bookings']), $label('active_bookings_description')],
            [$label('credits_sold'), number_format($data['total_credits_sold']), $label('credits_sold_description')],
            [$label('credits_consumed'), number_format($data['credits_consumed']), $label('credits_consumed_usage', ['percentage' => $used])],
            [$label('attendance_rate'), $rate, __('widgets.headline.attendance_rate_desc', $attendance)],
            [__('widgets.bookings.missed'), (string) $data['missed'], $trend === null
                ? __('widgets.headline.missed_no_trend')
                : __('widgets.headline.missed_trend', ['trend' => ($trend > 0 ? '+' : '') . $trend])],
            [$label('upcoming_full_sessions'), (string) $data['upcoming_full_sessions'], $label('upcoming_full_sessions_description')],
        ];
    }

    private function tile(string $group, string $key, int|float|string $value, bool $described = false): array
    {
        return [__("widgets.{$group}.{$key}"), $value, $described ? __("widgets.{$group}.{$key}_desc") : null];
    }

    private function users(): array
    {
        return [
            $this->tile('users', 'total', User::withTrashed()->count()),
            $this->tile('users', 'active', User::whereNull('deactivated_at')->count(), true),
            $this->tile('users', 'deactivated', User::whereNotNull('deactivated_at')->count(), true),
            $this->tile('users', 'unverified', User::whereNull('email_verified_at')->count(), true),
            $this->tile('users', 'deleted', User::onlyTrashed()->count(), true),
        ];
    }

    private function bookings(): array
    {
        $of = fn (BookingStatusEnum $status): int => Booking::query()->effectiveStatus($status)->count();
        $reserved = fn () => BookingSession::where('status', BookingSessionStatusEnum::RESERVED->value);

        return [
            $this->tile('bookings', 'total', Booking::query()->purchases()->count()),
            $this->tile('bookings', 'active', $of(BookingStatusEnum::ACTIVE), true),
            $this->tile('bookings', 'exhausted', $of(BookingStatusEnum::EXHAUSTED), true),
            $this->tile('bookings', 'expired', $of(BookingStatusEnum::EXPIRED), true),
            $this->tile('bookings', 'cancelled', $of(BookingStatusEnum::CANCELLED)),
            $this->tile('bookings', 'credits', (int) Booking::query()->effectiveStatus(BookingStatusEnum::ACTIVE)->sum('remaining_credits'), true),
            $this->tile('bookings', 'total_reservations', BookingSession::count()),
            $this->tile('bookings', 'reserved', $reserved()->whereHas('classSession', fn ($session) => $session->notStarted())->count(), true),
            $this->tile('bookings', 'attended', BookingSession::where('attendance_status', AttendanceStatusEnum::ATTENDED->value)->count(), true),
            $this->tile('bookings', 'cancelled_sessions', BookingSession::where('status', BookingSessionStatusEnum::CANCELLED->value)->count()),
            $this->tile('bookings', 'missed', $reserved()->where('attendance_status', AttendanceStatusEnum::MISSED->value)->whereHas('classSession', fn ($session) => $session->ended())->count(), true),
        ];
    }

    private function classes(): array
    {
        $of = fn (ClassStatusEnum $status): int => Classes::where('status', $status->value)->count();
        $sessions = fn (ClassSessionStatusEnum $status) => ClassSession::where('status', $status->value);

        return [
            $this->tile('classes', 'total', Classes::withTrashed()->count()),
            $this->tile('classes', 'active', $of(ClassStatusEnum::ACTIVE), true),
            $this->tile('classes', 'inactive', $of(ClassStatusEnum::INACTIVE)),
            $this->tile('classes', 'today', $sessions(ClassSessionStatusEnum::SCHEDULED)->whereDate('date', StudioTime::now()->toDateString())->count(), true),
            $this->tile('classes', 'scheduled', $sessions(ClassSessionStatusEnum::SCHEDULED)->notStarted()->count(), true),
            $this->tile('classes', 'completed', $sessions(ClassSessionStatusEnum::COMPLETED)->count()),
            $this->tile('classes', 'cancelled', $sessions(ClassSessionStatusEnum::CANCELLED)->count()),
            $this->tile('classes', 'instructors', Instructor::count()),
            $this->tile('classes', 'categories', ClassCategory::count()),
        ];
    }

    private function notifications(): array
    {
        $total = AppNotification::count();
        $read = AppNotification::whereNotNull('read_at')->count();

        return [
            $this->tile('notifications', 'total', $total),
            $this->tile('notifications', 'unread', $total - $read, true),
            $this->tile('notifications', 'read', $read, true),
            $this->tile('notifications', 'read_rate', ($total > 0 ? round(($read / $total) * 100) : 0) . '%', true),
            $this->tile('notifications', 'sent_today', AppNotification::where('created_at', '>=', StudioTime::now()->startOfDay()->utc())->count()),
        ];
    }

    private function insights(): array
    {
        $locale = app()->getLocale();
        $na = __('widgets.insights.na');
        $label = fn (string $key): string => __("widgets.insights.{$key}");

        $settings = UserSetting::count();
        $enabled = UserSetting::where('allow_notifications', true)->count();
        $package = Package::withCount('bookings')->orderByDesc('bookings_count')->first();
        $pattern = RecurrencePattern::withCount('classes')->orderByDesc('classes_count')->first();
        $peak = ClassSession::select('start_time', DB::raw('count(*) as total'))->groupBy('start_time')->orderByDesc('total')->first();
        $duration = ClassSession::select('start_time', 'end_time')->get()
            ->avg(fn ($session) => Carbon::parse($session->start_time)->diffInMinutes(Carbon::parse($session->end_time)));

        return [
            [$label('notifications_optin'), ($settings > 0 ? round(($enabled / $settings) * 100) : 0) . '%', __('widgets.insights.notifications_optin_desc', ['enabled' => $enabled, 'total' => $settings])],
            [$label('most_booked_package'), ($package?->getTranslation('name', $locale) ?? $na) . ' (' . ($package?->bookings_count ?? 0) . '×)', $label('most_booked_package_desc')],
            [$label('most_used_recurrence'), ($pattern?->getTranslation('label', $locale) ?? $na) . ' (' . ($pattern?->classes_count ?? 0) . ')', $label('most_used_recurrence_desc')],
            [$label('avg_spots'), round((float) (ClassSession::avg('total_spots') ?? 0), 1), $label('avg_spots_desc')],
            [$label('peak_time'), $peak ? Carbon::parse($peak->start_time)->format('g:i A') . ' (' . $peak->total . ')' : $na, $label('peak_time_desc')],
            [$label('avg_duration'), __('widgets.insights.avg_duration_value', ['value' => round((float) ($duration ?? 0))]), $label('avg_duration_desc')],
        ];
    }

    private function languages(): array
    {
        $total = UserSetting::count();

        return Language::where('is_active', true)->withCount('userSettings')->orderByDesc('user_settings_count')->get()
            ->map(fn (Language $language): array => [
                $language->name,
                ($total > 0 ? round(($language->user_settings_count / $total) * 100) : 0) . '%',
                __('widgets.language.users_count', ['count' => $language->user_settings_count]) . ' · ' . __($language->direction === 'rtl' ? 'widgets.language.rtl' : 'widgets.language.ltr'),
            ])
            ->all();
    }

    private function topPerformers(): array
    {
        $locale = app()->getLocale();
        $na = __('widgets.top_performers.na');
        $label = fn (string $key, array $replace = []): string => __("widgets.top_performers.{$key}", $replace);
        $with = fn (string $name, string $suffix, int $count): string => $name . ' (' . $label($suffix, ['count' => $count]) . ')';
        $attended = fn () => BookingSession::where('attendance_status', AttendanceStatusEnum::ATTENDED->value);

        $instructor = Instructor::withCount('classes')->orderByDesc('classes_count')->first();
        $taught = $instructor ? $attended()->whereHas('classSession.class', fn ($query) => $query->where('instructor_id', $instructor->id))->count() : 0;
        $bySessions = Classes::withCount('sessions')->orderByDesc('sessions_count')->first();
        $byAttendance = BookingSession::select('class_sessions.class_id', DB::raw('count(*) as attendance_count'))
            ->join('class_sessions', 'booking_sessions.class_session_id', '=', 'class_sessions.id')
            ->where('booking_sessions.attendance_status', AttendanceStatusEnum::ATTENDED->value)
            ->groupBy('class_sessions.class_id')->orderByDesc('attendance_count')->first();
        $attendedClass = $byAttendance ? Classes::find($byAttendance->class_id) : null;
        $categories = ClassCategory::withCount('classes')->orderByDesc('classes_count')->limit(3)->get();
        $category = $categories->first();
        $buyer = User::withCount('bookings')->orderByDesc('bookings_count')->first();
        $regular = BookingSession::select('bookings.user_id', DB::raw('count(*) as attended_count'))
            ->join('bookings', 'booking_sessions.booking_id', '=', 'bookings.id')
            ->where('booking_sessions.attendance_status', AttendanceStatusEnum::ATTENDED->value)
            ->groupBy('bookings.user_id')->orderByDesc('attended_count')->first();
        $regularUser = $regular ? User::find($regular->user_id) : null;

        return [
            [$label('top_instructor'), $with($instructor?->getTranslation('name', $locale) ?? $na, 'classes_suffix', (int) ($instructor?->classes_count ?? 0)), $label('top_instructor_desc', ['count' => $taught])],
            [$label('most_sessions'), $with($bySessions?->getTranslation('title', $locale) ?? $na, 'sessions_suffix', (int) ($bySessions?->sessions_count ?? 0)), $label('most_sessions_desc')],
            [$label('top_attendance'), $with($attendedClass?->getTranslation('title', $locale) ?? $na, 'attended_suffix', (int) ($byAttendance?->attendance_count ?? 0)), $label('top_attendance_desc')],
            [$label('top_categories'), $category ? $with($category->getTranslation('name', $locale), 'classes_suffix', (int) $category->classes_count) : $na, $categories->map(fn (ClassCategory $each): string => $each->getTranslation('name', $locale) . ': ' . $each->classes_count)->implode(' · ')],
            [$label('most_packages'), $with($buyer?->fullname ?? $na, 'packages_suffix', (int) ($buyer?->bookings_count ?? 0)), $label('most_packages_desc')],
            [$label('most_active'), $with($regularUser?->fullname ?? $na, 'attended_suffix', (int) ($regular?->attended_count ?? 0)), $label('most_active_desc')],
        ];
    }
}
