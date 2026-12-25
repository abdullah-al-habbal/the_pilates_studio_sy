<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Testimonial;

use App\Commands\Admin\Operations\ListTestimonialsCommand;
use App\Models\Testimonial;
use App\Support\Operations\DatabaseSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class TestimonialEloquentRepository
{
    public function __construct(private readonly Testimonial $model) {}

    public function getActiveOrdered(): Collection
    {
        return $this->model->newQuery()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();
    }

    /** One page of what the panel asked for. */
    public function search(ListTestimonialsCommand $command): LengthAwarePaginator
    {
        $query = $this->model->newQuery()
            ->when($command->status !== 'all', fn (Builder $rows) => $rows->where('is_active', $command->status === 'shown'));

        DatabaseSearch::apply($query, ['name', 'role', 'quote'], $command->search);

        match ($command->sort) {
            'newest' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            default => $query->orderBy('sort_order')->orderBy('id'),
        };

        $found = $query->paginate($command->perPage, page: $command->page);

        // Deleting the last row of the last page must not leave an empty page.
        return $found->isEmpty() && $command->page > 1 ? $query->paginate($command->perPage, page: $found->lastPage()) : $found;
    }

    /** @return array{firstId: int|null, lastId: int|null, total: int, shown: int} first and last in website order */
    public function summary(): array
    {
        return [
            'firstId' => $this->model->newQuery()->orderBy('sort_order')->orderBy('id')->value('id'),
            'lastId' => $this->model->newQuery()->orderByDesc('sort_order')->orderByDesc('id')->value('id'),
            'total' => $this->model->newQuery()->count(),
            'shown' => $this->model->newQuery()->where('is_active', true)->count(),
        ];
    }

    public function findOrFail(int $id): Testimonial
    {
        return $this->model->newQuery()->findOrFail($id);
    }

    public function findForUpdateOrFail(int $id): Testimonial
    {
        return $this->model->newQuery()->lockForUpdate()->findOrFail($id);
    }

    /** @return Collection<int, Testimonial> locked until the transaction ends */
    public function allOrderedForUpdate(): Collection
    {
        return $this->model->newQuery()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
    }

    public function nextSortOrder(): int
    {
        return (int) $this->model->newQuery()->max('sort_order') + 1;
    }

    public function newModel(): Testimonial
    {
        return $this->model->newInstance();
    }

    public function save(Testimonial $testimonial): void
    {
        $testimonial->save();
    }

    public function delete(Testimonial $testimonial): void
    {
        $testimonial->delete();
    }

    public function avatarIsUsed(string $path): bool
    {
        return $this->model->newQuery()->where('avatar', $path)->exists();
    }
}
