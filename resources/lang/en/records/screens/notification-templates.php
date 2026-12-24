<?php

declare(strict_types=1);

return [
    'notification-templates' => [
        'title' => 'Notification texts',
        'description' => 'Ready-made texts the system sends to clients.',
        'add' => 'Add text',
        'key' => 'System name',
        'key_hint' => 'Used by the system, for example session_reminder. Changing it stops the system from finding the text.',
        'title_field' => 'Title',
        'body' => 'Message',
        'body_hint' => 'These are replaced when sent: :class, :instructor, :time, :date',
        'enabled' => 'Enabled',
        'data' => 'Extra data',
        'data_name' => 'Name',
        'data_value' => 'Value',
        'on' => 'On',
        'off' => 'Off',
        'status' => 'Status',
        'details' => 'Details',
        'sort_key' => 'System name',
    ],
];
