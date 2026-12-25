<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations;

final readonly class ListTestimonialsCommand
{
    /**
     * @param  'all'|'shown'|'hidden'  $status
     * @param  'order'|'newest'|'oldest'  $sort
     */
    public function __construct(
        public string $search = '',
        public string $status = 'all',
        public int $page = 1,
        public string $sort = 'order',
        public int $perPage = 20,
    ) {}
}
