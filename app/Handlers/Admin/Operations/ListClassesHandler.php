<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Operations;

use App\Commands\Admin\Operations\ListClassesCommand;
use App\Enums\ClassSessionStatusEnum;
use App\Models\Classes;
use App\Models\Instructor;
use App\Support\Operations\DatabaseSearch;
use App\Support\Time\StudioTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListClassesHandler
{
    private const SEARCHABLE = ['title', 'instructor.name', 'category.name'];

    public function handle(ListClassesCommand $command): LengthAwarePaginator
    {
        $upcoming = fn (Builder $sessions): Builder => $sessions
            ->whereDate('date', '>=', StudioTime::now()->toDateString())
            ->where('status', ClassSessionStatusEnum::SCHEDULED->value);

        $query = Classes::query()
            ->with(['instructor:id,name', 'category:id,name', 'recurrencePattern:id,name,label,interval_days,frequency_unit,frequency_interval', 'primaryImage'])
            ->withCount(['bookingSessions', 'sessions as upcoming_sessions_count' => $upcoming])
            ->when($command->deleted === 'all', fn (Builder $query) => $query->withTrashed())
            ->when($command->deleted === 'deleted', fn (Builder $query) => $query->onlyTrashed())
            ->when($command->status, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($command->instructorId, fn (Builder $query, int $id) => $query->where('instructor_id', $id))
            ->when($command->categoryId, fn (Builder $query, int $id) => $query->where('class_category_id', $id))
            ->when($command->upcoming === 'yes', fn (Builder $query) => $query->whereHas('sessions', $upcoming))
            ->when($command->upcoming === 'no', fn (Builder $query) => $query->whereDoesntHave('sessions', $upcoming));

        DatabaseSearch::apply($query, self::SEARCHABLE, $command->search);

        $locale = app()->getLocale();

        match ($command->sort) {
            'oldest' => $query->oldest(),
            'title' => $query->orderBy("title->{$locale}"),
            'instructor' => $query->orderBy(Instructor::query()->select("name->{$locale}")->whereColumn('instructors.id', 'classes.instructor_id')->limit(1)),
            'start_date' => $query->orderByDesc('start_date'),
            'start_time' => $query->orderBy('start_time'),
            'spots' => $query->orderByDesc('total_spots'),
            'status' => $query->orderBy('status'),
            default => $query->latest(),
        };

        // Equal values must not move between pages.
        return $query->orderBy('id', $command->sort === 'oldest' ? 'asc' : 'desc')->paginate($command->perPage, page: $command->page);
    }
}
