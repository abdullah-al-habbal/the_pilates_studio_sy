<?php

declare(strict_types=1);

namespace App\Enums\Finance;

enum PaymentDirectionEnum: string
{
    case IN = 'in';
    case OUT = 'out';
}
