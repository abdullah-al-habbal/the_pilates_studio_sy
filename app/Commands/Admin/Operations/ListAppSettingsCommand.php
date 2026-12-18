<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations;

final readonly class ListAppSettingsCommand
{
    /** @param string|null $group null is the first group; ignored while searching */
    public function __construct(
        public string $search = '',
        public ?string $group = null,
    ) {}
}
