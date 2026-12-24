<?php

// filePath: app/Repositories/Eloquent/Instructor/InstructorEloquentRepository.php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Instructor;

use App\Enums\AttendanceStatusEnum;
use App\Enums\BookingSessionStatusEnum;
use App\Enums\ClassStatusEnum;
use App\Models\Instructor;
use Illuminate\Database\Eloquent\Collection;

class InstructorEloquentRepository
{
    public function getActiveWithProfile(): Collection
    {
        return Instructor::query()
            ->whereHas('classes', fn ($q) => $q->where('status', ClassStatusEnum::ACTIVE))
            ->with(['classes' => fn ($q) => $q->where('status', ClassStatusEnum::ACTIVE)])
            ->get();
    }

    /** Ranked by attended seats in the instructor's classes. */
    public function getTopByAttendance(int $limit = 5): Collection
    {
        return Instructor::with([
            'classes' => function ($query) {
                $query->withCount([
                    'bookingSessions as attended_seats_count' => fn ($seats) => $seats
                        ->where('booking_sessions.status', BookingSessionStatusEnum::RESERVED)
                        ->where('booking_sessions.attendance_status', AttendanceStatusEnum::ATTENDED),
                ]);
            },
        ])
            ->get()
            ->each(fn (Instructor $instructor) => $instructor->setAttribute('attended_count', (int) $instructor->classes->sum('attended_seats_count')))
            ->sortByDesc('attended_count')
            ->take($limit);
    }

    public function find(int $id, array $includes = []): ?Instructor
    {
        $includes = $this->normalize($includes);
        $includes = $this->allowed($includes);

        return Instructor::query()
            ->with($this->relations($includes))
            ->find($id);
    }

    private function allowed(array $includes): array
    {
        $allowed = [
            'classes',
            'classes.category',
            'classes.primaryImage',
        ];

        return array_values(array_intersect($includes, $allowed));
    }

    private function normalize(array $includes): array
    {
        $result = [];

        foreach ($includes as $include) {
            $parts = explode('.', $include);

            while ($parts) {
                $result[] = implode('.', $parts);
                array_pop($parts);
            }
        }

        return array_values(array_unique($result));
    }

    private function relations(array $includes): array
    {
        $relations = [];

        if (in_array('classes', $includes)) {
            $relations['classes'] = function ($q) {
                $q->where('status', ClassStatusEnum::ACTIVE)
                    ->latest();
            };
        }

        if (in_array('classes.category', $includes)) {
            $relations['classes.category'] = fn ($q) => $q;
        }

        if (in_array('classes.primaryImage', $includes)) {
            $relations['classes.primaryImage'] = fn ($q) => $q;
        }

        return $relations;
    }
}
