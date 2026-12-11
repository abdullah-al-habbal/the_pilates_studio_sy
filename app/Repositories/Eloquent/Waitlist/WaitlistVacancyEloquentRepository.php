<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent\Waitlist;

use App\Enums\Waitlist\WaitlistVacancyCloseReasonEnum;
use App\Enums\Waitlist\WaitlistVacancyFilledViaEnum;
use App\Enums\Waitlist\WaitlistVacancyModeEnum;
use App\Enums\Waitlist\WaitlistVacancyStatusEnum;
use App\Models\WaitlistVacancy;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class WaitlistVacancyEloquentRepository
{
    public function __construct(
        private readonly WaitlistVacancy $model,
    ) {}

    public function create(array $attributes): WaitlistVacancy
    {
        return $this->model->newQuery()->create($attributes);
    }

    public function find(int $id, bool $lock = false): ?WaitlistVacancy
    {
        return $this->model->newQuery()->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
    }

    public function update(WaitlistVacancy $vacancy, array $attributes): WaitlistVacancy
    {
        $vacancy->fill($attributes)->save();

        return $vacancy->refresh();
    }

    public function countOpen(int $classSessionId): int
    {
        return $this->model->newQuery()->open()->where('class_session_id', $classSessionId)->count();
    }

    public function heldCounts(array $classSessionIds): array
    {
        if ($classSessionIds === []) {
            return [];
        }

        return $this->model->newQuery()
            ->open()
            ->whereIn('class_session_id', $classSessionIds)
            ->whereHas('offers', fn ($query) => $query->where('status', 'pending'))
            ->selectRaw('class_session_id, COUNT(*) AS held')
            ->groupBy('class_session_id')
            ->pluck('held', 'class_session_id')
            ->map(fn ($held): int => (int) $held)
            ->all();
    }

    public function existsForSession(int $classSessionId): bool
    {
        return $this->model->newQuery()->where('class_session_id', $classSessionId)->exists();
    }

    /**
     * @return Collection<int, WaitlistVacancy>
     */
    public function openForSession(int $classSessionId): Collection
    {
        return $this->model->newQuery()
            ->open()
            ->where('class_session_id', $classSessionId)
            ->orderBy('id')
            ->get();
    }

    /**
     * Newest open vacancies first: the ones to give up when capacity goes down.
     * Urgent ones (no automatic offer running) go before automatic ones.
     *
     * @return list<int>
     */
    public function newestOpenIds(int $classSessionId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        return $this->model->newQuery()
            ->open()
            ->where('class_session_id', $classSessionId)
            ->orderByRaw('CASE WHEN mode = ? THEN 0 ELSE 1 END', [WaitlistVacancyModeEnum::URGENT->value])
            ->orderByDesc('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>|null  $ids  null = every open vacancy of the session
     */
    public function closeOpen(
        int $classSessionId,
        WaitlistVacancyStatusEnum $status,
        WaitlistVacancyCloseReasonEnum $reason,
        CarbonInterface $at,
        ?array $ids = null,
    ): int {
        return $this->model->newQuery()
            ->open()
            ->where('class_session_id', $classSessionId)
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->update([
                'status' => $status->value,
                'close_reason' => $reason->value,
                'closed_at' => $at,
                'updated_at' => $at,
            ]);
    }

    /**
     * Marks the admin alert as sent. Returns false when another process already sent it.
     */
    public function claimUrgentNotification(int $id, CarbonInterface $at): bool
    {
        return $this->model->newQuery()
            ->whereKey($id)
            ->whereNull('urgent_notified_at')
            ->update(['urgent_notified_at' => $at]) === 1;
    }

    /**
     * Oldest open vacancies first: the ones a direct booking takes.
     *
     * @return list<int>
     */
    public function oldestOpenIds(int $classSessionId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        return $this->model->newQuery()
            ->open()
            ->where('class_session_id', $classSessionId)
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function openIdsToFill(int $classSessionId, int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }

        return $this->model->newQuery()
            ->open()
            ->where('class_session_id', $classSessionId)
            ->orderByRaw("EXISTS (SELECT 1 FROM waitlist_offers o WHERE o.vacancy_id = waitlist_vacancies.id AND o.status = 'pending')")
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Marks open vacancies as filled. Only rows still open change.
     *
     * @param  list<int>  $ids
     */
    public function markFilled(
        array $ids,
        WaitlistVacancyFilledViaEnum $via,
        CarbonInterface $at,
        ?int $entryId = null,
        ?int $bookingSessionId = null,
        ?int $offerId = null,
    ): int {
        if ($ids === []) {
            return 0;
        }

        return $this->model->newQuery()
            ->open()
            ->whereIn('id', $ids)
            ->update([
                'status' => WaitlistVacancyStatusEnum::FILLED->value,
                'filled_via' => $via->value,
                'filled_entry_id' => $entryId,
                'filled_booking_session_id' => $bookingSessionId,
                'filled_offer_id' => $offerId,
                'closed_at' => $at,
                'updated_at' => $at,
            ]);
    }

    /**
     * @return list<int>
     */
    public function sessionIdsWithOpenVacancies(): array
    {
        return $this->model->newQuery()
            ->open()
            ->distinct()
            ->pluck('class_session_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
