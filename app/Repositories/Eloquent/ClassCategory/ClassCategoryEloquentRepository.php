<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\ClassCategory;

use App\Models\ClassCategory;
use Illuminate\Database\Eloquent\Collection;

class ClassCategoryEloquentRepository
{
    /** Ranked by attended seats, not by sessions somebody attended. */
    public function getTopByAttendance(int $limit = 3): Collection
    {
        return ClassCategory::with([
            'classes' => function ($query) {
                $query->withCount([
                    'bookingSessions as attended_seats_count' => fn ($seats) => $seats->attended(),
                ]);
            },
        ])
            ->withCount('classes')
            ->get()
            ->each(fn (ClassCategory $category) => $category->setAttribute('attended_count', (int) $category->classes->sum('attended_seats_count')))
            ->sortByDesc('attended_count')
            ->take($limit);
    }
}
