<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Operations;

use Illuminate\Foundation\Http\FormRequest;

/** What every list of the panel accepts: a search, a page and its size. The subclasses add who may ask and their own filters. */
class ListPageRequest extends FormRequest
{
    public const PER_PAGE = 20;

    /** Also the most that can be selected at once. */
    public const MAX_PER_PAGE = 100;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:' . self::MAX_PER_PAGE],
            ...$this->filterRules(),
        ];
    }

    /** @return array<string, mixed> */
    protected function filterRules(): array
    {
        return [];
    }

    public function search(): string
    {
        return trim((string) $this->validated('search'));
    }

    /** The one row a link points to, when it is not on the page that is shown. */
    public function onlyId(): ?int
    {
        return $this->validated('id') === null ? null : (int) $this->validated('id');
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? static::PER_PAGE);
    }
}
