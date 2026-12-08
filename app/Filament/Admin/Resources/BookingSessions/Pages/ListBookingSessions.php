<?php

namespace App\Filament\Admin\Resources\BookingSessions\Pages;

use App\Filament\Admin\Resources\BookingSessions\BookingSessionResource;
use App\Filament\Admin\Support\BookingSessionActions;
use Filament\Resources\Pages\ListRecords;

class ListBookingSessions extends ListRecords
{
    protected static string $resource = BookingSessionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            BookingSessionActions::reserve(),
        ];
    }
}
