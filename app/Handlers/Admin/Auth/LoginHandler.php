<?php

declare(strict_types=1);

namespace App\Handlers\Admin\Auth;

use App\Commands\Admin\Auth\LoginCommand;
use App\Services\Auth\AdminAuthService;
use App\Services\Log\LoggingService;
use Illuminate\Validation\ValidationException;

final readonly class LoginHandler
{
    public function __construct(
        private AdminAuthService $auth,
        private LoggingService $logger,
    ) {}

    /** @throws ValidationException */
    public function handle(LoginCommand $command): void
    {
        $wait = $this->auth->secondsUntilNextTry($command->email, $command->ip);

        if ($wait > 0) {
            throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => $wait])]);
        }

        if (! $this->auth->attempt($command->email, $command->password, $command->remember, $command->ip)) {
            $this->logger->warning('Admin sign-in refused', ['ip' => $command->ip]);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
    }
}
