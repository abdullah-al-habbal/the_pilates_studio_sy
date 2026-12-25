<?php

declare(strict_types=1);

namespace App\Services\Records;

use App\Exceptions\DomainException;
use App\Exceptions\FinancialRuleException;
use App\Exceptions\RecordConflictException;
use App\Exceptions\RecordRefusedException;
use App\Models\User;
use App\Records\Screen;
use App\Services\Log\LoggingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Listing, saving and acting on the records of any screen. */
final readonly class RecordsService
{
    public function __construct(private LoggingService $logger) {}

    /** @param array<string, string> $filters */
    public function list(Screen $screen, string $search, array $filters, ?string $sort, int $page, int $perPage = Screen::PER_PAGE): LengthAwarePaginator
    {
        $query = $screen->query();

        foreach ($screen->filters() as $key => $filter) {
            $value = $filters[$key] ?? $filter['default'] ?? '';

            $allowed = match ($filter['type'] ?? 'select') {
                'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1,
                'lookup' => ctype_digit($value),
                default => array_key_exists($value, $filter['options']),
            };

            if ($value !== '' && $allowed) {
                $filter['apply']($query, $value);
            }
        }

        if (trim($search) !== '') {
            $screen->search($query, trim($search));
        }

        $sorts = $screen->sorts();
        ($sorts[$sort] ?? reset($sorts))[1]($query);
        // Equal values must not move between pages.
        $query->orderByDesc($query->getModel()->getQualifiedKeyName());

        $found = $query->paginate($perPage, page: $page);

        // Deleting the last row of the last page must not leave an empty page.
        return $found->isEmpty() && $found->currentPage() > 1
            ? $query->paginate($perPage, page: $found->lastPage())
            : $found;
    }

    public function find(Screen $screen, int $id): Model
    {
        return $screen->query()->whereKey($id)->firstOrFail();
    }

    /** @param array<string, mixed> $data */
    public function save(Screen $screen, ?int $id, array $data, ?string $version, User $actor): Model
    {
        $record = DB::transaction(function () use ($screen, $id, $data, $version, $actor): Model {
            if ($id === null) {
                if (! $screen->canCreate()) {
                    throw new RecordRefusedException($screen->common('errors.not_allowed'));
                }

                return $screen->save(null, $data, $actor);
            }

            $record = $screen->query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (! $screen->canEdit($record)) {
                throw new RecordRefusedException($screen->common('errors.not_allowed'));
            }

            if (! hash_equals($screen->version($record), (string) $version)) {
                throw new RecordConflictException($screen->common('errors.conflict'));
            }

            return $screen->save($record, $data, $actor);
        });

        $this->logger->info('Record saved', ['screen' => $screen->key(), 'id' => $record->getKey(), 'actor_id' => $actor->id]);

        return $record;
    }

    /**
     * Services called from a screen keep their own transactions, so none is opened here.
     *
     * @param  array<string, mixed>  $data
     */
    public function run(Screen $screen, int $id, string $action, array $data, User $actor): string
    {
        $record = $this->find($screen, $id);
        $allowed = array_map(fn ($offered): string => $offered->key, $screen->allActions($record));

        if (! in_array($action, $allowed, true)) {
            $reason = match ($action) {
                'delete' => $screen->canDelete($record),
                'force_delete' => $screen->canForceDelete($record),
                default => false,
            };

            throw new RecordRefusedException(is_string($reason) ? $reason : $screen->common('errors.not_allowed'));
        }

        $message = match ($action) {
            'delete' => tap($screen->common('deleted_message'), fn () => $screen->delete($record, $actor)),
            'force_delete' => tap($screen->common('deleted_message'), fn () => $screen->forceDelete($record, $actor)),
            'restore' => tap($screen->common('restored_message'), fn () => $screen->restore($record, $actor)),
            default => $screen->run($record, $action, $data, $actor),
        };

        $this->logger->warning('Record action', ['screen' => $screen->key(), 'id' => $id, 'action' => $action, 'actor_id' => $actor->id]);

        return $message;
    }

    /**
     * One after the other. What a rule refuses is left as it is and counted.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $data
     *
     * @return array{done: int, skipped: int, reason: string|null}
     */
    public function bulk(Screen $screen, array $ids, string $action, array $data, User $actor): array
    {
        $result = ['done' => 0, 'skipped' => 0, 'reason' => null];

        foreach ($ids as $id) {
            try {
                $this->run($screen, $id, $action, $data, $actor);
                $result['done']++;
            } catch (DomainException|FinancialRuleException $e) {
                $result['skipped']++;
                $result['reason'] ??= $e->getMessage();
            } catch (ModelNotFoundException) {
                $result['skipped']++;
            }
        }

        return $result;
    }

    /** Helps screens keep list queries to one page of relations. */
    public static function with(Builder $query, string ...$relations): Builder
    {
        return $query->with($relations);
    }
}
