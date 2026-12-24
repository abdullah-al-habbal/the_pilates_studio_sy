<?php

declare(strict_types=1);

namespace App\Commands\Admin\Auth;

final readonly class LoginCommand
{
    public function __construct(
        public string $email,
        #[\SensitiveParameter]
        public string $password,
        public bool $remember,
        public string $ip,
    ) {}
}
