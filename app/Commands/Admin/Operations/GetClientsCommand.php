<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations;

final readonly class GetClientsCommand
{
    public function __construct(
        public string $search = '',
        public int $page = 1,
        public ?string $cursor = null,
        public ?string $pagination = null,
        public ?string $filter = null,
        public int $perPage = 20,
    ) {}
}
