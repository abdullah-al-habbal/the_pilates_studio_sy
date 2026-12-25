<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Services\Booking\BookingService;
use App\Services\BookingSession\BookingSessionService;
use App\Services\ClassCategory\ClassCategoryService;
use App\Services\ClassSession\ClassSessionService;
use App\Services\Instructor\InstructorService;
use App\Services\User\UserService;
use App\Support\Time\StudioTime;
use Illuminate\Support\Collection;

class StatsService
{
    public function __construct(
        private readonly BookingService $bookingService,
        private readonly BookingSessionService $bookingSessionService,
        private readonly ClassCategoryService $classCategoryService,
        private readonly ClassSessionService $classSessionService,
        private readonly InstructorService $instructorService,
        private readonly UserService $userService,
    ) {}

    public function getOverviewStats(): array
    {
        $totalActiveUsers = $this->userService->countActiveUsers();
        $activeBookings = $this->bookingService->countActive();
        $totalCreditsSold = $this->bookingService->sumTotalCredits();
        // A credit is taken when the seat is reserved, so a class still ahead has not been used yet.
        $creditsAhead = $this->bookingSessionService->countReservedAhead();
        $creditsConsumed = max(0, $this->bookingService->sumUsedCredits() - $creditsAhead);
        $attendance = $this->bookingSessionService->recentAttendance(30);
        // From the first of the month: a month before the 31st would otherwise overflow back into this month.
        $month = StudioTime::now()->startOfMonth();
        $lastMonth = $month->subMonth();
        $missedCurrent = $this->bookingSessionService->countMissedForMonth($month->month, $month->year);
        // Up to the same day: this month is still running.
        $missedPrevious = $this->bookingSessionService->countMissedForMonth($lastMonth->month, $lastMonth->year, StudioTime::now()->day);
        $missedTrend = $missedPrevious > 0
            ? (int) round((($missedCurrent - $missedPrevious) / $missedPrevious) * 100)
            : null;
        $upcomingFullSessions = $this->classSessionService->countUpcomingFullSessions();

        return [
            'total_active_users' => $totalActiveUsers,
            'active_bookings' => $activeBookings,
            'total_credits_sold' => $totalCreditsSold,
            'credits_consumed' => $creditsConsumed,
            'credits_ahead' => $creditsAhead,
            'attendance' => $attendance,
            'missed' => $missedCurrent,
            'missed_trend' => $missedTrend,
            'upcoming_full_sessions' => $upcomingFullSessions,
        ];
    }

    public function getTopInstructors(int $limit = 5): Collection
    {
        return $this->instructorService->getTopInstructors($limit);
    }

    public function getTopCategories(int $limit = 3): Collection
    {
        return $this->classCategoryService->getTopCategories($limit);
    }

    public function getAttendanceTrend(int $days = 30): Collection
    {
        return $this->bookingSessionService->getAttendanceTrend($days);
    }
}
