<?php

declare(strict_types=1);

return [
    'currencies' => [
        'title' => 'Currencies',
        'description' => 'Money the studio accepts and its exchange rates. Every rate change is recorded.',
        'add' => 'Add currency',
        'code' => 'Code',
        'code_hint' => 'Three letters, for example USD or SYP',
        'name' => 'Name',
        'symbol' => 'Symbol',
        'decimals' => 'Decimal places',
        'rate' => 'Exchange rate',
        'rate_hint' => 'How much of this currency equals 1 :base',
        'base_hint' => 'This is the base currency: its rate is always 1.',
        'enabled' => 'Enabled',
        'base' => 'Base currency',
        'on' => 'On',
        'off' => 'Off',
        'details' => 'Details',
        'sort_code' => 'Code',
        'sort_rate' => 'Exchange rate',
        'sort_decimals' => 'Decimal places',
        'sort_updated' => 'Recently changed',
        'base_stays_on' => 'The base currency cannot be turned off.',
        'delete_base' => 'The base currency cannot be deleted.',
        'delete_used' => 'Prices or money records use this currency. Turn it off instead.',
    ],
];
