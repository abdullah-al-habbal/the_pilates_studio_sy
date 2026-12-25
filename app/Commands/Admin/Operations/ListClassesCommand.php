<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations;

final readonly class ListClassesCommand
{
    public const SORTS = ['newest', 'oldest', 'title', 'instructor', 'start_date', 'start_time', 'spots', 'status'];

    /**
     * @param  'active'|'deleted'|'all'  $deleted
     * @param  'yes'|'no'|null  $upcoming  has sessions still to come
     */
    public function __construct(
        public string $search = '',
        public ?string $status = null,
        public ?int $instructorId = null,
        public ?int $categoryId = null,
        public string $deleted = 'active',
        public ?string $upcoming = null,
        public string $sort = 'newest',
        public int $page = 1,
        public int $perPage = 20,
    ) {}
}
