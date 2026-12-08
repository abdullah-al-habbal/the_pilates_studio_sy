<?php

declare(strict_types=1);

return [
    // Multi-currency split payments (docs/finance/payment-ledger.md). When false the legacy
    // single-currency flows keep working; the ledger is still written (one line) so reports stay complete.
    'split_enabled' => (bool) env('PAYMENTS_SPLIT_ENABLED', false),

    // Maximum decimals accepted for a system rate or a manual override. Storage is DECIMAL(20,8).
    'rate_max_decimals' => 4,
];
