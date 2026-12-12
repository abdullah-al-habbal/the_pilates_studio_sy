<?php

// filePath: app/Enums/Api/ErrorCodeEnum.php

declare(strict_types=1);

namespace App\Enums\Api;

enum ErrorCodeEnum: string
{
    // General errors (400-499)
    case BAD_REQUEST = 'BAD_REQUEST';
    case UNAUTHORIZED = 'UNAUTHORIZED';
    case FORBIDDEN = 'FORBIDDEN';
    case NOT_FOUND = 'NOT_FOUND';
    case METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';
    case UNPROCESSABLE_ENTITY = 'UNPROCESSABLE_ENTITY';
    case TOO_MANY_REQUESTS = 'TOO_MANY_REQUESTS';

    // Validation errors
    case VALIDATION_FAILED = 'VALIDATION_FAILED';
    case INVALID_INPUT = 'INVALID_INPUT';
    case MISSING_REQUIRED_FIELD = 'MISSING_REQUIRED_FIELD';

    // Authentication errors
    case INVALID_CREDENTIALS = 'INVALID_CREDENTIALS';
    case TOKEN_EXPIRED = 'TOKEN_EXPIRED';
    case TOKEN_INVALID = 'TOKEN_INVALID';
    case TOKEN_MISSING = 'TOKEN_MISSING';
    case EMAIL_NOT_VERIFIED = 'EMAIL_NOT_VERIFIED';
    case EMAIL_ALREADY_VERIFIED = 'EMAIL_ALREADY_VERIFIED';
    case ACCOUNT_LOCKED = 'ACCOUNT_LOCKED';
    case INVALID_VERIFICATION_CODE = 'INVALID_VERIFICATION_CODE';

    // Resource errors
    case RESOURCE_NOT_FOUND = 'RESOURCE_NOT_FOUND';
    case RESOURCE_ALREADY_EXISTS = 'RESOURCE_ALREADY_EXISTS';
    case RESOURCE_CONFLICT = 'RESOURCE_CONFLICT';
    case RESOURCE_LOCKED = 'RESOURCE_LOCKED';

    // Business logic errors
    case INSUFFICIENT_PERMISSIONS = 'INSUFFICIENT_PERMISSIONS';
    case OPERATION_NOT_ALLOWED = 'OPERATION_NOT_ALLOWED';
    case INSUFFICIENT_CREDITS = 'INSUFFICIENT_CREDITS';
    case BOOKING_ALREADY_EXISTS = 'BOOKING_ALREADY_EXISTS';
    case SESSION_FULL = 'SESSION_FULL';
    case SESSION_EXPIRED = 'SESSION_EXPIRED';
    case CLASS_CANCELLED = 'CLASS_CANCELLED';
    case INVALID_BOOKING_STATUS = 'INVALID_BOOKING_STATUS';

    // Freeze and booking lifecycle errors
    case FROZEN_USER = 'FROZEN_USER';
    case DEACTIVATED_USER = 'DEACTIVATED_USER';
    case NO_ACTIVE_BOOKING = 'NO_ACTIVE_BOOKING';
    case BOOKING_EXPIRED = 'BOOKING_EXPIRED';
    case ALREADY_RESERVED = 'ALREADY_RESERVED';
    case CANCELLATION_WINDOW_PASSED = 'CANCELLATION_WINDOW_PASSED';
    case OUT_OF_STOCK = 'OUT_OF_STOCK';
    case ENDPOINT_NOT_FOUND = 'ENDPOINT_NOT_FOUND';

    // Waitlist errors
    case WAITLIST_NOT_AVAILABLE = 'WAITLIST_NOT_AVAILABLE';
    case ALREADY_ON_WAITLIST = 'ALREADY_ON_WAITLIST';
    case WAITLIST_LIMIT_REACHED = 'WAITLIST_LIMIT_REACHED';
    case WAITLIST_ENTRY_CLOSED = 'WAITLIST_ENTRY_CLOSED';
    case WAITLIST_ENTRY_NOT_FOUND = 'WAITLIST_ENTRY_NOT_FOUND';
    case WAITLIST_NO_PENDING_OFFER = 'WAITLIST_NO_PENDING_OFFER';
    case WAITLIST_OFFER_EXPIRED = 'WAITLIST_OFFER_EXPIRED';
    case WAITLIST_NO_FREE_SPOT = 'WAITLIST_NO_FREE_SPOT';
    case WAITLIST_FULL = 'WAITLIST_FULL';
    case WAITLIST_TIME_CONFLICT = 'WAITLIST_TIME_CONFLICT';

    // Mobile app errors
    case APP_VERSION_REQUIRED = 'APP_VERSION_REQUIRED';
    case APP_VERSION_OUTDATED = 'APP_VERSION_OUTDATED';
    case INVALID_PLATFORM = 'INVALID_PLATFORM';

    // Header errors
    case MISSING_REQUIRED_HEADERS = 'MISSING_REQUIRED_HEADERS';
    case INVALID_HEADER_VALUE = 'INVALID_HEADER_VALUE';

    case SERVER_CONFIGURATION_ERROR = 'SERVER_CONFIGURATION_ERROR';
    case INTERNAL_SERVER_ERROR = 'INTERNAL_SERVER_ERROR';

    public function getMessage(): string
    {
        return match ($this) {
            // General errors
            self::BAD_REQUEST => 'Invalid request',
            self::UNAUTHORIZED => 'Authentication required',
            self::FORBIDDEN => 'Access denied',
            self::NOT_FOUND => 'Resource not found',
            self::METHOD_NOT_ALLOWED => 'Method not allowed',
            self::UNPROCESSABLE_ENTITY => 'Unable to process the request',
            self::TOO_MANY_REQUESTS => 'Too many requests',

            // Validation errors
            self::VALIDATION_FAILED => 'Validation failed',
            self::INVALID_INPUT => 'Invalid input provided',
            self::MISSING_REQUIRED_FIELD => 'Required field is missing',

            // Authentication errors
            self::INVALID_CREDENTIALS => 'Invalid email or password',
            self::TOKEN_EXPIRED => 'Authentication token has expired',
            self::TOKEN_INVALID => 'Invalid authentication token',
            self::TOKEN_MISSING => 'Authentication token is missing',
            self::EMAIL_NOT_VERIFIED => 'Email address not verified',
            self::EMAIL_ALREADY_VERIFIED => 'Email is already verified.',
            self::ACCOUNT_LOCKED => 'Account has been locked',
            self::INVALID_VERIFICATION_CODE => 'Invalid verification code',

            // Resource errors
            self::RESOURCE_NOT_FOUND => 'Requested resource not found',
            self::RESOURCE_ALREADY_EXISTS => 'Resource already exists',
            self::RESOURCE_CONFLICT => 'Resource conflict detected',
            self::RESOURCE_LOCKED => 'Resource is locked',

            // Business logic errors
            self::INSUFFICIENT_PERMISSIONS => 'Insufficient permissions',
            self::OPERATION_NOT_ALLOWED => 'Operation not allowed',
            self::INSUFFICIENT_CREDITS => 'Insufficient credits',
            self::BOOKING_ALREADY_EXISTS => 'Booking already exists',
            self::SESSION_EXPIRED => 'Session has expired',
            self::CLASS_CANCELLED => 'Class has been cancelled',
            self::INVALID_BOOKING_STATUS => 'Invalid booking status',

            // Freeze and booking lifecycle errors
            self::FROZEN_USER => 'Your account is currently frozen. Please contact support.',
            self::DEACTIVATED_USER => 'Your account has been deactivated.',
            self::NO_ACTIVE_BOOKING => 'No active booking with credits available',
            self::BOOKING_EXPIRED => 'Your package has expired',
            self::ALREADY_RESERVED => 'You have already reserved this session',
            self::WAITLIST_NOT_AVAILABLE => 'This session has no waitlist: it is not full, has started, or was cancelled',
            self::ALREADY_ON_WAITLIST => 'You are already on the waitlist for this session',
            self::WAITLIST_LIMIT_REACHED => 'You have reached the maximum number of waitlists',
            self::WAITLIST_ENTRY_CLOSED => 'This waitlist entry is already closed',
            self::WAITLIST_ENTRY_NOT_FOUND => 'Waitlist entry not found',
            self::WAITLIST_NO_PENDING_OFFER => 'There is no spot offer waiting for your answer',
            self::WAITLIST_OFFER_EXPIRED => 'The time to confirm this spot has run out',
            self::WAITLIST_NO_FREE_SPOT => 'This class has no free spot to assign',
            self::WAITLIST_FULL => 'The waitlist of this session is full',
            self::WAITLIST_TIME_CONFLICT => 'You are already on a waitlist that overlaps this session in time',
            self::CANCELLATION_WINDOW_PASSED => 'Cancellation window has passed (24h before session)',
            self::OUT_OF_STOCK => 'This item is out of stock',
            self::SESSION_FULL => 'This session has reached full capacity',
            self::ENDPOINT_NOT_FOUND => 'Endpoint not found',

            // Mobile app errors
            self::APP_VERSION_REQUIRED => 'App version header is required',
            self::APP_VERSION_OUTDATED => 'App version is outdated',
            self::INVALID_PLATFORM => 'Invalid platform specified',

            // Header errors
            self::MISSING_REQUIRED_HEADERS => 'Required headers are missing',
            self::INVALID_HEADER_VALUE => 'Invalid header value',
            self::SERVER_CONFIGURATION_ERROR => 'Server configuration error',
            self::INTERNAL_SERVER_ERROR => 'Internal server error',
        };
    }

    public function getStatusCode(): int
    {
        return match ($this) {
            self::BAD_REQUEST => 400,
            self::UNAUTHORIZED => 401,
            self::FORBIDDEN => 403,
            self::NOT_FOUND => 404,
            self::ENDPOINT_NOT_FOUND => 404,
            self::METHOD_NOT_ALLOWED => 405,
            self::UNPROCESSABLE_ENTITY => 422,
            self::TOO_MANY_REQUESTS => 429,
            self::VALIDATION_FAILED => 422,
            self::INVALID_INPUT => 422,
            self::MISSING_REQUIRED_FIELD => 422,
            self::INVALID_CREDENTIALS => 401,
            self::TOKEN_EXPIRED => 401,
            self::TOKEN_INVALID => 401,
            self::TOKEN_MISSING => 401,
            self::EMAIL_NOT_VERIFIED => 403,
            self::EMAIL_ALREADY_VERIFIED => 400,
            self::ACCOUNT_LOCKED => 403,
            self::INVALID_VERIFICATION_CODE => 422,
            self::FROZEN_USER => 403,
            self::DEACTIVATED_USER => 403,
            self::NO_ACTIVE_BOOKING => 422,
            self::BOOKING_EXPIRED => 422,
            self::ALREADY_RESERVED => 422,
            self::CANCELLATION_WINDOW_PASSED => 422,
            self::OUT_OF_STOCK => 422,
            self::SESSION_FULL => 422,
            self::WAITLIST_NOT_AVAILABLE => 422,
            self::ALREADY_ON_WAITLIST => 422,
            self::WAITLIST_LIMIT_REACHED => 422,
            self::WAITLIST_ENTRY_CLOSED => 422,
            self::WAITLIST_ENTRY_NOT_FOUND => 404,
            self::WAITLIST_NO_PENDING_OFFER => 422,
            self::WAITLIST_OFFER_EXPIRED => 422,
            self::WAITLIST_NO_FREE_SPOT => 422,
            self::WAITLIST_FULL => 422,
            self::WAITLIST_TIME_CONFLICT => 409,
            default => 400,
        };
    }
}
