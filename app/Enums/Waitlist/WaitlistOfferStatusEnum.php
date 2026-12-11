<?php

declare(strict_types=1);

namespace App\Enums\Waitlist;

enum WaitlistOfferStatusEnum: string
{
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    case DECLINED = 'declined';
    case EXPIRED = 'expired';
    case WITHDRAWN = 'withdrawn';
    case FAILED_INELIGIBLE = 'failed_ineligible';
}
