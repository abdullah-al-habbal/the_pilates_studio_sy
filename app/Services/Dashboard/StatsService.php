<?php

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
        $creditsConsumed = $this->bookingService->sumUsedCredits();
        $attendance = $this->bookingSessionService->recentAttendance(30);
        // From the first of the month: a month before the 31st would otherwise overflow back into this month.
        $month = StudioTime::now()->startOfMonth();
        $lastMonth = $month->subMonth();
        $missedCurrent = $this->bookingSessionService->countMissedForMonth($month->month, $month->year);
        $missedPrevious = $this->bookingSessionService->countMissedForMonth($lastMonth->month, $lastMonth->year);
        $missedTrend = $missedPrevious > 0
            ? (int) round((($missedCurrent - $missedPrevious) / $missedPrevious) * 100)
            : null;
        $cancellationRate = $this->calculateCancellationRate();
        $upcomingFullSessions = $this->classSessionService->countUpcomingFullSessions();
        $revenueByPackage = $this->bookingService->getRevenueByPackage();

        return [
            'total_active_users' => $totalActiveUsers,
            'active_bookings' => $activeBookings,
            'total_credits_sold' => $totalCreditsSold,
            'credits_consumed' => $creditsConsumed,
            'attendance' => $attendance,
            'attendance_trend' => $this->bookingSessionService->getAttendanceTrend(30)->values()->toArray(),
            'missed' => $missedCurrent,
            'missed_trend' => $missedTrend,
            'cancellation_rate' => $cancellationRate,
            'upcoming_full_sessions' => $upcomingFullSessions,
            'revenue_by_package' => $revenueByPackage,
        ];
    }

    private function calculateCancellationRate(): int
    {
        $total = $this->bookingSessionService->totalSessionsCount();
        $cancelled = $this->bookingSessionService->countCancelled();

        return $total > 0 ? (int) round(($cancelled / $total) * 100) : 0;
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
