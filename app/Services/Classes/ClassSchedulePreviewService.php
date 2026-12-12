<?php

declare(strict_types=1);

namespace App\Services\Classes;

use App\Enums\ClassSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Enums\WeekdayEnum;
use App\Models\Classes;
use App\Models\RecurrencePattern;
use App\Services\Validation\ClassScheduleValidationService;
use App\Services\Validation\SessionConflictDetector;
use App\ValueObjects\Scheduling\ScheduleConflictVO;
use Illuminate\Validation\ValidationException;

final readonly class ClassSchedulePreviewService
{
    private const DATE_PREVIEW_LIMIT = 12;

    private const CONFLICT_PREVIEW_LIMIT = 20;

    public function __construct(
        private SessionDateCalculator $calculator,
        private ClassScheduleValidationService $validator,
        private SessionConflictDetector $conflicts,
        private ClassSessionGenerationService $generation,
    ) {}

    /** Mirrors ClassesObserver::SCHEDULE_FIELDS: changing any of these regenerates every session. */
    private const SCHEDULE_FIELDS = ['start_date', 'end_date', 'start_time', 'end_time', 'recurrence_pattern_id', 'weekdays'];

    /**
     * Preview for the edit wizard. Reports what saving would really do to this class's sessions:
     *  - `unchanged`:  no schedule field changed, so nothing is regenerated (a status change to
     *                  active is still checked against the existing sessions);
     *  - `blocked`:    the schedule changed but customers booked sessions, so save is refused;
     *  - `regenerate`: the schedule changed, so every existing session is replaced. Those sessions
     *                  are deleted before the new ones are checked, so they never count as conflicts.
     *
     * @param  array<string, mixed>  $attributes  normalized class attributes (ClassInputNormalizer)
     *
     * @return array<string, mixed>
     */
    public function previewExisting(int $classId, array $attributes): array
    {
        $class = Classes::query()->findOrFail($classId);
        $existing = $class->sessions()->count();
        $willBeActive = ($attributes['status'] ?? $class->status->value) === ClassStatusEnum::ACTIVE->value;

        $probe = Classes::query()->findOrFail($classId)->fill($attributes);
        $changed = collect(self::SCHEDULE_FIELDS)->contains(fn (string $field): bool => $probe->isDirty($field));

        $base = [
            'existing_sessions' => $existing,
            'customised_sessions' => $changed ? $this->customisedSessionCount($class) : 0,
            'blocked_by_bookings' => false,
        ];

        if (! $changed) {
            // Activating the class, or handing it to another instructor, puts the existing sessions
            // in a new place on the calendar, so save checks them; so does the preview.
            $needsCheck = $willBeActive && ($class->status !== ClassStatusEnum::ACTIVE || $probe->isDirty('instructor_id'));
            $conflicts = $needsCheck
                ? $this->existingSessionConflicts($class, (int) ($attributes['instructor_id'] ?? 0) ?: null)
                : [];

            return $base + $this->emptyResult('unchanged', $existing, $conflicts);
        }

        if ($this->generation->hasBookings($class)) {
            return ['blocked_by_bookings' => true] + $base + $this->emptyResult('blocked', 0, []);
        }

        $pattern = isset($attributes['recurrence_pattern_id']) ? RecurrencePattern::find($attributes['recurrence_pattern_id']) : null;
        $instructorId = isset($attributes['instructor_id']) && $attributes['instructor_id'] !== '' ? (int) $attributes['instructor_id'] : null;

        return $base + $this->preview(
            startDate: $attributes['start_date'],
            endDate: $attributes['end_date'],
            startTime: $attributes['start_time'],
            endTime: $attributes['end_time'],
            weekdays: $attributes['weekdays'] ?? [],
            pattern: $pattern,
            instructorId: $instructorId,
            classId: null,
            excludeClassId: $classId,
            checkConflicts: $willBeActive,
            mode: 'regenerate',
        );
    }

    /**
     * Sessions that differ from what the class's stored schedule generates: dates added by hand,
     * generated dates removed, or a time, capacity or status edited on one session. Saving a new
     * schedule would discard these. There is no stored "edited" flag, so this compares against
     * regeneration, which is exactly what save would replace them with.
     */
    private function customisedSessionCount(Classes $class): int
    {
        try {
            $generated = collect($this->generation->datesFor($class))->map(fn ($date): string => $date->toDateString())->all();
        } catch (ValidationException) {
            return 0;
        }

        $sessions = $class->sessions()->get();
        $present = $sessions->map(fn ($session): string => $session->date->toDateString())->all();

        $edited = $sessions->filter(fn ($session): bool => ! in_array($session->date->toDateString(), $generated, true)
            || substr((string) $session->start_time, 0, 5) !== substr((string) $class->start_time, 0, 5)
            || substr((string) $session->end_time, 0, 5) !== substr((string) $class->end_time, 0, 5)
            || (int) $session->total_spots !== (int) $class->total_spots
            || $session->status === ClassSessionStatusEnum::CANCELLED)->count();

        return $edited + count(array_diff($generated, $present));
    }

    /** @return list<ScheduleConflictVO> */
    private function existingSessionConflicts(Classes $class, ?int $instructorId): array
    {
        return $class->sessions()->get()
            ->groupBy(fn ($session): string => $session->start_time . '|' . $session->end_time)
            ->flatMap(fn ($group) => $this->conflicts->detect(
                dates: $group->map(fn ($session) => $session->date->copy()->startOfDay())->all(),
                startTime: $group->first()->start_time,
                endTime: $group->first()->end_time,
                instructorId: $instructorId,
                classId: null,
                excludeClassId: (int) $class->id,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  list<ScheduleConflictVO>  $conflicts
     *
     * @return array<string, mixed>
     */
    private function emptyResult(string $mode, int $count, array $conflicts): array
    {
        return [
            'mode' => $mode,
            'count' => $count,
            'dates' => [],
            'last_date' => null,
            'has_more_dates' => false,
            'conflict_count' => count($conflicts),
            'conflicts' => collect($conflicts)->take(self::CONFLICT_PREVIEW_LIMIT)->map(fn (ScheduleConflictVO $conflict): array => $this->conflictRow($conflict))->all(),
            'has_more_conflicts' => count($conflicts) > self::CONFLICT_PREVIEW_LIMIT,
        ];
    }

    /** @return array<string, mixed> */
    private function conflictRow(ScheduleConflictVO $conflict): array
    {
        return [
            'date' => $conflict->date,
            'start_time' => $conflict->startTime,
            'end_time' => $conflict->endTime,
            'class_id' => $conflict->classId,
            'class_title' => $conflict->classTitle,
            'session_id' => $conflict->sessionId,
            'reason' => $conflict->reason,
            'description' => $conflict->describe(),
        ];
    }

    /**
     * Preview the exact dates and conflicts that final class persistence will use.
     *
     * @param  array<mixed>  $weekdays
     *
     * @return array{
     *     count: int,
     *     dates: list<string>,
     *     last_date: string,
     *     has_more_dates: bool,
     *     conflict_count: int,
     *     conflicts: list<array{
     *         date: string,
     *         start_time: string,
     *         end_time: string,
     *         class_id: int,
     *         class_title: string,
     *         session_id: int|null,
     *         reason: string,
     *         description: string
     *     }>,
     *     has_more_conflicts: bool
     * }
     */
    public function preview(
        mixed $startDate,
        mixed $endDate,
        mixed $startTime,
        mixed $endTime,
        array $weekdays,
        ?RecurrencePattern $pattern,
        ?int $instructorId,
        ?int $classId = null,
        ?int $excludeClassId = null,
        bool $checkConflicts = true,
        string $mode = 'create',
    ): array {
        $weekdayCases = WeekdayEnum::normalise($weekdays);

        $this->validator->assertExactlyOneMode(
            $pattern?->getKey() === null ? null : (int) $pattern->getKey(),
            $weekdayCases,
        );
        $this->validator->assertValidTimes($startTime, $endTime);
        $this->validator->assertEndDatePresent($endDate);
        $this->validator->assertValidWindow(
            $startDate,
            $endDate,
            $pattern?->interval_days,
            $pattern?->resolvedFrequencyUnit(),
            $pattern?->resolvedFrequencyInterval(),
        );

        $dates = $weekdayCases !== []
            ? $this->calculator->forWeekdays($startDate, $endDate, $weekdayCases)
            : $this->calculator->forRecurrence(
                $startDate,
                $endDate,
                $pattern->resolvedFrequencyUnit(),
                $pattern->resolvedFrequencyInterval(),
            );

        if ($dates === []) {
            throw ValidationException::withMessages([
                'end_date' => __('dashboard.resources.classes.validation.no_sessions_generated'),
            ]);
        }

        $conflicts = $checkConflicts
            ? $this->conflicts->detect(
                dates: $dates,
                startTime: $startTime,
                endTime: $endTime,
                instructorId: $instructorId,
                classId: $classId,
                excludeClassId: $excludeClassId,
            )
            : [];

        return [
            'mode' => $mode,
            'count' => count($dates),
            'dates' => collect($dates)
                ->take(self::DATE_PREVIEW_LIMIT)
                ->map(fn ($date): string => $date->toDateString())
                ->values()
                ->all(),
            'last_date' => end($dates)->toDateString(),
            'has_more_dates' => count($dates) > self::DATE_PREVIEW_LIMIT,
            'conflict_count' => count($conflicts),
            'conflicts' => collect($conflicts)
                ->take(self::CONFLICT_PREVIEW_LIMIT)
                ->map(fn (ScheduleConflictVO $conflict): array => $this->conflictRow($conflict))
                ->values()
                ->all(),
            'has_more_conflicts' => count($conflicts) > self::CONFLICT_PREVIEW_LIMIT,
        ];
    }
}
