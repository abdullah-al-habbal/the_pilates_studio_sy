<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Waitlist;

use App\Enums\Waitlist\WaitlistOfferStatusEnum;
use App\Models\WaitlistOffer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

class WaitlistOfferEloquentRepository
{
    public function __construct(
        private readonly WaitlistOffer $model,
    ) {}

    public function create(array $attributes): WaitlistOffer
    {
        return $this->model->newQuery()->create($attributes);
    }

    public function findPendingForEntry(int $entryId, bool $lock = false): ?WaitlistOffer
    {
        return $this->model->newQuery()->where('entry_id', $entryId)
            ->where('status', WaitlistOfferStatusEnum::PENDING->value)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->first();
    }

    public function findPendingByIdForUser(int $offerId, int $userId, int $sessionId): ?WaitlistOffer
    {
        return $this->model->newQuery()->whereKey($offerId)->where('status', WaitlistOfferStatusEnum::PENDING->value)
            ->whereHas('entry', fn (Builder $query) => $query->where('user_id', $userId)->where('class_session_id', $sessionId))->first();
    }

    public function pendingForUserAndSession(int $userId, int $sessionId): ?WaitlistOffer
    {
        return $this->model->newQuery()->where('status', WaitlistOfferStatusEnum::PENDING->value)
            ->whereHas('entry', fn (Builder $query) => $query->where('user_id', $userId)->where('class_session_id', $sessionId))->first();
    }

    /** @return list<WaitlistOffer> */
    public function pendingForUser(int $userId): array
    {
        return $this->model->newQuery()->with('entry')->where('status', WaitlistOfferStatusEnum::PENDING->value)
            ->whereHas('entry', fn (Builder $query) => $query->where('user_id', $userId))->orderBy('expires_at')->get()->all();
    }

    public function hasPendingForVacancy(int $vacancyId): bool
    {
        return $this->model->newQuery()->where('vacancy_id', $vacancyId)
            ->where('status', WaitlistOfferStatusEnum::PENDING->value)->exists();
    }

    /** @return list<WaitlistOffer> */
    public function due(): array
    {
        return $this->model->newQuery()->where('status', WaitlistOfferStatusEnum::PENDING->value)
            ->where('expires_at', '<=', now())->orderBy('id')->get()->all();
    }

    /** @param list<int> $vacancyIds @return list<WaitlistOffer> */
    public function pendingForVacancies(array $vacancyIds): array
    {
        if ($vacancyIds === []) {
            return [];
        }

        return $this->model->newQuery()->whereIn('vacancy_id', $vacancyIds)
            ->where('status', WaitlistOfferStatusEnum::PENDING->value)->lockForUpdate()->get()->all();
    }

    public function update(WaitlistOffer $offer, array $attributes): WaitlistOffer
    {
        $offer->fill($attributes)->save();

        return $offer->refresh();
    }

    /**
     * Ends every pending offer of the given entries.
     *
     * @param  list<int>  $entryIds
     */
    public function endPendingForEntries(array $entryIds, WaitlistOfferStatusEnum $status, CarbonInterface $at): int
    {
        if ($entryIds === []) {
            return 0;
        }

        return $this->model->newQuery()
            ->whereIn('entry_id', $entryIds)
            ->where('status', WaitlistOfferStatusEnum::PENDING->value)
            ->update(['status' => $status->value, 'responded_at' => $at, 'updated_at' => $at]);
    }

    /**
     * Ends every pending offer of the given vacancies.
     *
     * @param  list<int>  $vacancyIds
     */
    public function endPendingForVacancies(array $vacancyIds, WaitlistOfferStatusEnum $status, CarbonInterface $at): int
    {
        if ($vacancyIds === []) {
            return 0;
        }

        return $this->model->newQuery()
            ->whereIn('vacancy_id', $vacancyIds)
            ->where('status', WaitlistOfferStatusEnum::PENDING->value)
            ->update(['status' => $status->value, 'responded_at' => $at, 'updated_at' => $at]);
    }
}
