<?php

declare(strict_types=1);

namespace App\Enums\Finance;

enum RefundTargetKindEnum: string
{
    case WHOLE_BASE = 'whole_base';
    case FULL_REMAINING = 'full_remaining';
    case LEGACY_SAME_CURRENCY = 'legacy_same_currency';
}
