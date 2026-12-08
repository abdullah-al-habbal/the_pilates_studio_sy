<?php

declare(strict_types=1);

namespace App\Enums\Finance;

enum PaymentOriginEnum: string
{
    case PAID = 'paid';
    case FREE = 'free';
    case LEGACY = 'legacy';
    case LEGACY_UNRECORDED = 'legacy_unrecorded';
}
