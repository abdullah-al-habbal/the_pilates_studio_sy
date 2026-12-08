<?php

declare(strict_types=1);

namespace App\Support\Finance;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Makes a keyed write safe against concurrent duplicates: a replayed request returns the row the
 * first request created instead of surfacing the unique-index violation as a 500.
 *
 * Call it OUTSIDE the caller's DB transaction so the losing transaction is already rolled back.
 */
final class IdempotentWrite
{
    /**
     * @template T
     *
     * @param  callable(): T  $write
     * @param  callable(): (T|null)  $find  looks the existing row up by its idempotency key
     * @param  (callable(T): bool)|null  $sameRequest  true when the existing row belongs to this same request (same actor/entity); a key reused for anything else is refused, never replayed
     *
     * @return T
     */
    public static function run(?string $key, callable $write, callable $find, ?callable $sameRequest = null): mixed
    {
        if ($key === null || $key === '') {
            return $write();
        }

        $existing = $find();

        if ($existing !== null) {
            return self::replay($existing, $sameRequest);
        }

        try {
            return $write();
        } catch (UniqueConstraintViolationException $e) {
            $existing = $find();

            if ($existing === null) {
                throw $e;
            }

            return self::replay($existing, $sameRequest);
        }
    }

    private static function replay(mixed $existing, ?callable $sameRequest): mixed
    {
        if ($sameRequest !== null && ! $sameRequest($existing)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This idempotency key was already used for a different request.',
            ]);
        }

        return $existing;
    }
}
