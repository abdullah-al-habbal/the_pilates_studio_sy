<?php

declare(strict_types=1);

return [
    // Maximum decimals accepted for an exchange rate. Storage is DECIMAL(20,8).
    'rate_max_decimals' => 4,

    // Mobile purchases wait for staff to confirm the money. After this many hours an unconfirmed
    // one is cancelled (it never held credits or ledger lines).
    'pending_purchase_ttl_hours' => (int) env('PENDING_PURCHASE_TTL_HOURS', 72),
];
