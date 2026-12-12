<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Scheduler\Waitlist;

use App\Enums\Api\ErrorCodeEnum;
use App\Exceptions\WaitlistException;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Throwable;

trait AdminWaitlistResponses
{
    use ApiResponseTrait;

    private function waitlistError(Throwable $e, string $operation, array $context): JsonResponse
    {
        if ($e instanceof WaitlistException) {
            // Staff see the rule in their own voice ("This client …"); session-state messages
            // (WAITLIST_NOT_AVAILABLE, NOT_FOUND) already read the same for both.
            $key = 'waitlist.admin.errors.' . $e->errorCode->value;
            $message = ! $e->hasCustomMessage && Lang::has($key) ? __($key, $e->replace) : $e->getMessage();

            // `errors` lets the scheduler's request() helper show the message as a field error on 422.
            return $this->error($e->errorCode, $message, $e->errorCode->getStatusCode(), ['waitlist' => [$message]] + ($e->conflict === [] ? [] : ['conflict' => $e->conflict]));
        }

        Log::error('[Waitlist:Admin] ' . $operation . ' failed', $context + [
            'exception' => $e::class,
            'message' => $e->getMessage(),
        ]);

        return $this->error(ErrorCodeEnum::INTERNAL_SERVER_ERROR, 'The waitlist could not be updated.', 500);
    }
}
