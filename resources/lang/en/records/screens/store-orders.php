<?php

declare(strict_types=1);

return [
    'store-orders' => [
        'title' => 'Store orders',
        'description' => 'Every store sale. Money is returned through a refund, never by editing an order.',
        'add' => 'New sale',
        'item' => 'Item',
        'item_option' => ':stock in stock, :price',
        'quantity' => 'Quantity',
        'currency' => 'Currency',
        'currency_hint' => 'Used when no payment lines are given below.',
        'payments' => 'Payment in several currencies',
        'payments_hint' => 'Optional. The lines together must equal the price exactly.',
        'amount' => 'Amount',
        'ordered' => 'Sold on',
        'person' => 'Client',
        'person_hint' => 'Leave empty to add a new client below.',
        'new_fullname' => 'New client: full name',
        'new_phone' => 'New client: phone',
        'new_email' => 'New client: email',
        'walk_in' => 'Walk-in',
        'phone' => 'Phone',
        'total' => 'Total',
        'unit_price' => 'Unit price',
        'paid' => 'Paid',
        'rate' => 'Exchange rate at sale',
        'details' => 'Details',
        'sort_date' => 'Newest sales',
        'sort_item' => 'Item',
        'sort_total' => 'Highest paid',
        'sort_person' => 'Client',
        'sort_rate' => 'Exchange rate',
        'delete_paid' => 'This order has been paid. Only the main admin can delete it.',
        'delete_blocked' => 'This order has a refund, so it is kept.',
    ],
];
