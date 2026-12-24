<?php

declare(strict_types=1);

use App\Records\Screens;

// Records screens of the Operation Panel, in sidebar order.
return [
    Screens\StaticPagesScreen::class,
    Screens\InstructorsScreen::class,
    Screens\BookingSessionsScreen::class,
    Screens\WaitlistScreen::class,
    Screens\ClassCategoriesScreen::class,
    Screens\BookingsScreen::class,
    Screens\PackagesScreen::class,
    Screens\StoreOrdersScreen::class,
    Screens\StoreItemsScreen::class,
    Screens\MerchandiseCategoriesScreen::class,
    Screens\UsersScreen::class,
    Screens\AppNotificationsScreen::class,
    Screens\CurrenciesScreen::class,
    Screens\NotificationTemplatesScreen::class,
    Screens\LanguagesScreen::class,
    Screens\RecurrencePatternsScreen::class,
];
