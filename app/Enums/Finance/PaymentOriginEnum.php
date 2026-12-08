<?php

declare(strict_types=1);

namespace App\Enums\Finance;

enum PaymentOriginEnum: string
{
    /** Requested but no money confirmed yet: never has ledger lines, never counted as revenue. */
    case PENDING = 'pending';
    case PAID = 'paid';
    case FREE = 'free';
    case LEGACY = 'legacy';
    case LEGACY_UNRECORDED = 'legacy_unrecorded';
}
