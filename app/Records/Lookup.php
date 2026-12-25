<?php

declare(strict_types=1);

namespace App\Records;

use App\Support\Operations\DatabaseSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A list too long to send whole: the picker asks the server for one page of what staff type. */
final readonly class Lookup
{
    public const PER_PAGE = 20;

    /**
     * @param  \Closure(): Builder  $query  what can be chosen, in the order it is offered
     * @param  list<string>  $searchable  see DatabaseSearch
     * @param  \Closure(Model): string  $label
     */
    public function __construct(private \Closure $query, private array $searchable, private \Closure $label) {}

    /** @return array{items: list<array{value: string, label: string}>, more: bool} */
    public function page(string $search, int $page): array
    {
        $query = ($this->query)();
        DatabaseSearch::apply($query, $this->searchable, $search);
        $found = $query->orderBy($query->getModel()->getQualifiedKeyName())->simplePaginate(self::PER_PAGE, page: $page);

        return ['items' => array_map($this->option(...), $found->items()), 'more' => $found->hasMorePages()];
    }

    /** Null when it cannot be chosen. @return array{value: string, label: string}|null */
    public function find(mixed $value): ?array
    {
        $record = is_numeric($value) ? ($this->query)()->whereKey((int) $value)->first() : null;

        return $record === null ? null : $this->option($record);
    }

    /** @return array{value: string, label: string} */
    private function option(Model $record): array
    {
        return ['value' => (string) $record->getKey(), 'label' => ($this->label)($record)];
    }
}
