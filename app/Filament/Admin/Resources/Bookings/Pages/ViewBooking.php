<?php

// filePath: app/Filament/Admin/Resources/Bookings/Pages/ViewBooking.php

namespace App\Filament\Admin\Resources\Bookings\Pages;

use App\Filament\Admin\Resources\Bookings\BookingResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewBooking extends ViewRecord
{
    protected static string $resource = BookingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->label(__('dashboard.resources.bookings.actions.edit')),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }
}
