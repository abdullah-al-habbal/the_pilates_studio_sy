<?php

declare(strict_types=1);

namespace App\Enums\Finance;

enum PaymentRateSourceEnum: string
{
    case SYSTEM = 'system';
    case ORIGINAL_RATE = 'original_rate';
    case MANUAL_OVERRIDE = 'manual_override';
    case LEGACY_SNAPSHOT = 'legacy_snapshot';
    case LEGACY_MISSING = 'legacy_missing';
}
