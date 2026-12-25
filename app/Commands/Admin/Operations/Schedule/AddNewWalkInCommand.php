<?php

declare(strict_types=1);

namespace App\Commands\Admin\Operations\Schedule;

final readonly class AddNewWalkInCommand
{
    public function __construct(
        public int $sessionId,
        public string $fullname,
        public string $phoneNumber,
        public ?string $email,
        public ?string $dateOfBirth,
        public string $password,
        public int $adminId,
    ) {}
}
