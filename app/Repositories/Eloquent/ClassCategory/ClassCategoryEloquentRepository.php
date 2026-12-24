<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\ClassCategory;

use App\Enums\AttendanceStatusEnum;
use App\Models\ClassCategory;
use Illuminate\Database\Eloquent\Collection;

class ClassCategoryEloquentRepository
{
    public function getTopByAttendance(int $limit = 3): Collection
    {
        return ClassCategory::with([
            'classes' => function ($query) {
                $query->withCount([
                    'sessions as attended_sessions_count' => function ($q) {
                        $q->whereHas('bookingSessions', fn ($bsq) => $bsq->where('attendance_status', AttendanceStatusEnum::ATTENDED));
                    },
                ]);
            },
        ])
            ->withCount('classes')
            ->get()
            ->each(fn (ClassCategory $category) => $category->setAttribute('attended_count', (int) $category->classes->sum('attended_sessions_count')))
            ->sortByDesc('attended_count')
            ->take($limit);
    }
}
