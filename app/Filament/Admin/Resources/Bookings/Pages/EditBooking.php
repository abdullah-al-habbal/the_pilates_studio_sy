<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Bookings\Pages;

use App\Filament\Admin\Resources\Bookings\BookingResource;
use App\Services\Booking\BookingEditService;
use Carbon\Carbon;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditBooking extends EditRecord
{
    protected static string $resource = BookingResource::class;

    public function getMaxContentWidth(): string
    {
        return 'full';
    }

    protected function getHeaderActions(): array
    {
        // No delete / force-delete: removing a booking removes its revenue. Refund or cancel instead.
        return [
            ViewAction::make(),
        ];
    }

    /**
     * Only the purchase and expiry dates are editable here, through the audited edit service.
     * Package, price, credits and status are money/credit facts: they change through purchase,
     * refund, freeze and session flows only.
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(BookingEditService::class)->updateDates(
                $record->id,
                Carbon::parse($data['purchased_at'] ?? $record->purchased_at),
                filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at']) : null,
                (int) auth()->id(),
            );
        } catch (ValidationException $e) {
            Notification::make()->title('Booking not updated')->body(collect($e->errors())->flatten()->implode(' '))->danger()->send();
            $this->halt();
        }
    }
}
