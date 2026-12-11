<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\Api\ErrorCodeEnum;
use Illuminate\Support\Facades\Lang;

/**
 * A waitlist rule refused the request. Carries the API error code so Actions can return it as is.
 * Without an explicit message it uses `waitlist.errors.<CODE>` in the request's language, falling
 * back to the code's English message.
 */
final class WaitlistException extends DomainException
{
    public readonly bool $hasCustomMessage;

    public function __construct(
        public readonly ErrorCodeEnum $errorCode,
        ?string $message = null,
    ) {
        $key = 'waitlist.errors.' . $errorCode->value;
        $this->hasCustomMessage = $message !== null;

        parent::__construct($message ?? (Lang::has($key) ? __($key) : $errorCode->getMessage()));
    }
}
