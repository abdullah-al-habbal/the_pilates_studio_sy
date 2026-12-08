<?php

declare(strict_types=1);

return [
    // Multi-currency split payments (docs/finance/payment-ledger.md): always on, not env-controlled.
    // Tests may override it to false to exercise the legacy single-currency code path.
    'split_enabled' => true,

    // Maximum decimals accepted for a system rate or a manual override. Storage is DECIMAL(20,8).
    'rate_max_decimals' => 4,

    // Mobile purchases wait for staff to confirm the money. After this many hours an unconfirmed
    // one is cancelled (it never held credits or ledger lines).
    'pending_purchase_ttl_hours' => (int) env('PENDING_PURCHASE_TTL_HOURS', 72),
];
