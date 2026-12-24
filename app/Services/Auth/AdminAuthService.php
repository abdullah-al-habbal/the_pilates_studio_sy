<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Contracts\Auth\Factory;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Session sign-in for staff. Clients sign in through the mobile API and get a token (AuthService). */
final readonly class AdminAuthService
{
    /** Tries per minute for one address on one account, and for one address on any account. */
    private const PER_ACCOUNT = 5;

    private const PER_IP = 20;

    public function __construct(
        private Factory $auth,
    ) {}

    /** Seconds to wait before another try, or 0. */
    public function secondsUntilNextTry(string $email, string $ip): int
    {
        $wait = 0;

        foreach ($this->limits($email, $ip) as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key), 1);
            }
        }

        return $wait;
    }

    /** A client, or an admin who is not active, gets the same answer as a wrong password. */
    public function attempt(string $email, #[\SensitiveParameter] string $password, bool $remember, string $ip): bool
    {
        foreach (array_keys($this->limits($email, $ip)) as $key) {
            RateLimiter::hit($key);
        }

        $signedIn = $this->guard()->attemptWhen(
            ['email' => $email, 'password' => $password],
            fn (User $user): bool => $user->canAccessOperations(),
            $remember,
        );

        if ($signedIn) {
            RateLimiter::clear($this->accountKey($email, $ip));
        }

        return $signedIn;
    }

    public function logout(): void
    {
        $this->guard()->logout();
    }

    /** @return array<string, int> limiter key => tries per minute */
    private function limits(string $email, string $ip): array
    {
        return [$this->accountKey($email, $ip) => self::PER_ACCOUNT, "admin-login:{$ip}" => self::PER_IP];
    }

    private function accountKey(string $email, string $ip): string
    {
        return 'admin-login:' . sha1(Str::lower($email)) . "|{$ip}";
    }

    private function guard(): StatefulGuard
    {
        return $this->auth->guard('web');
    }
}
