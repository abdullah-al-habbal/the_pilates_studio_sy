<?php

declare(strict_types=1);

namespace App\Actions\V1\Waitlist;

use App\Enums\Api\ErrorCodeEnum;
use App\Exceptions\WaitlistException;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Shared error mapping for the waitlist Actions: a refused waitlist rule returns its own code;
 * anything else is logged with context and returns the standard internal error.
 */
trait WaitlistActionResponses
{
    use ApiResponseTrait;

    private function waitlistError(Throwable $e, string $operation, array $context = []): JsonResponse
    {
        if ($e instanceof WaitlistException) {
            return $this->error(
                $e->errorCode,
                $e->getMessage(),
                $e->errorCode->getStatusCode(),
                $e->conflict === [] ? null : ['conflict' => $e->conflict],
            );
        }

        Log::error('[Waitlist] ' . $operation . ' failed', $context + [
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);

        return $this->error(ErrorCodeEnum::INTERNAL_SERVER_ERROR, 'The waitlist request could not be completed.', 500);
    }
}
