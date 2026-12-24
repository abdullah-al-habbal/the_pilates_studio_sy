<?php

declare(strict_types=1);

namespace App\Commands\Admin\Auth;

use App\Models\User;

final readonly class UpdateProfileCommand
{
    public function __construct(
        public User $user,
        public string $fullname,
        public string $email,
        /** Null keeps the password as it is. */
        #[\SensitiveParameter]
        public ?string $newPassword,
    ) {}
}
