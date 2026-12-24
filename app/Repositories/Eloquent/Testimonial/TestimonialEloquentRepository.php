<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Testimonial;

use App\Models\Testimonial;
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

    /** @return Collection<int, Testimonial> every testimonial in website order */
    public function allOrdered(): Collection
    {
        return $this->model->newQuery()->orderBy('sort_order')->orderBy('id')->get();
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
