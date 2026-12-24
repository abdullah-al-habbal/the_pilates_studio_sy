<?php

declare(strict_types=1);

return [
    'notification-templates' => [
        'title' => 'نصوص الإشعارات',
        'description' => 'النصوص الجاهزة التي يرسلها النظام للعملاء.',
        'add' => 'إضافة نص',
        'key' => 'اسم النظام',
        'key_hint' => 'يستخدمه النظام، مثل session_reminder. تغييره يمنع النظام من العثور على النص.',
        'title_field' => 'العنوان',
        'body' => 'الرسالة',
        'body_hint' => 'تُستبدل عند الإرسال: ‎:class و‎:instructor و‎:time و‎:date',
        'enabled' => 'مفعّل',
        'data' => 'بيانات إضافية',
        'data_name' => 'الاسم',
        'data_value' => 'القيمة',
        'on' => 'مفعّل',
        'off' => 'متوقف',
        'status' => 'الحالة',
        'details' => 'التفاصيل',
        'sort_key' => 'اسم النظام',
    ],
];
