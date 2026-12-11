<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Scheduler;

use App\Enums\AttendanceStatusEnum;
use App\Models\BookingSession;
use App\Queries\Admin\Scheduler\GetSessionDetailsQuery;
use App\Repositories\Eloquent\ClassSession\ClassSessionEloquentRepository;
use App\Services\Log\LoggingService;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Support\Carbon;

final readonly class GetSessionDetailsHandler
{
    public function __construct(
        private ClassSessionEloquentRepository $repository,
        private LoggingService $logger,
        private WaitlistService $waitlist,
    ) {}

    public function handle(GetSessionDetailsQuery $query): array
    {
        $this->logger->info('[Scheduler:GetSessionDetails] Fetching session details', [
            'session_id' => $query->sessionId,
        ]);

        $session = $this->repository->findWithDetails($query->sessionId);

        $locale = app()->getLocale();

        $title = match (true) {
            is_array($session->class?->title) => $session->class->title[$locale]
            ?? $session->class->title['en']
            ?? '[MISSING:class.title.translation]',
            ! is_null($session->class?->title) => $session->class->title,
            is_null($session->class) => '[MISSING:class_session.class_relation]',
            default => '[MISSING:class.title]',
        };

        $instructor = $session->class?->instructor?->name
            ?? ($session->class ? '[MISSING:instructor.name]' : '[MISSING:class_relation→instructor]');

        $activeSessions = $session->bookingSessions
            ->filter(fn (BookingSession $bs) => $bs->isReserved());

        $reserved = $activeSessions->count();
        $capacity = (int) ($session->total_spots ?? 0);
        $fillPct = $capacity > 0
            ? min(100, (int) round($reserved / $capacity * 100))
            : 0;

        $bookings = $activeSessions
            ->filter(fn (BookingSession $bs) => $bs->attendance_status !== AttendanceStatusEnum::MISSED)
            ->map(fn (BookingSession $bs) => [
                'id' => $bs->id,
                'status' => $bs->status?->value ?? '[MISSING:booking_session.status]',
                'attendance' => $bs->attendance_status?->value ?? null,
                'user' => $bs->booking?->user
                    ? [
                        'id' => $bs->booking->user->id,
                        'name' => $bs->booking->user->fullname ?? '[MISSING:user.fullname]',
                        'phone' => $bs->booking->user->phone_number ?? '[MISSING:user.phone_number]',
                        'initial' => mb_strtoupper(
                            mb_substr($bs->booking->user->fullname ?? '?', 0, 1),
                        ),
                        'credits' => $bs->booking->user->total_remaining_credits ?? 0,
                    ]
                    : null,
            ])
            ->values();

        $this->logger->info('[Scheduler:GetSessionDetails] Session details fetched', [
            'session_id' => $query->sessionId,
            'reserved' => $reserved,
            'capacity' => $capacity,
            'fill_pct' => $fillPct,
            'bookings' => $bookings->count(),
        ]);

        return [
            'id' => $session->id,
            'title' => $title,
            'instructor' => $instructor,
            'date' => $session->date?->format('M j, Y') ?? '[MISSING:session.date]',
            'start_time' => isset($session->start_time) ? Carbon::parse($session->start_time)->format('g:i A') : '[MISSING:session.start_time]',
            'end_time' => isset($session->end_time) ? Carbon::parse($session->end_time)->format('g:i A') : '[MISSING:session.end_time]',
            'capacity' => $capacity,
            'reserved' => $reserved,
            'fill_pct' => $fillPct,
            'available_spots' => $capacity > 0 ? max(0, $capacity - $reserved) : null,
            'is_full' => $capacity > 0 && $reserved >= $capacity,
            'waitlist_count' => $this->waitlist->liveCount($session->id),
            'bookings' => $bookings,
        ];
    }
}
