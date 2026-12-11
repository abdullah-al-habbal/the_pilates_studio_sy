<?php

declare(strict_types=1);

namespace App\Filament\Admin\Support;

use App\Enums\BookingStatusEnum;
use App\Enums\ClassSessionStatusEnum;
use App\Models\Booking;
use App\Models\BookingSession;
use App\Models\ClassSession;
use App\Services\BookingSession\BookingSessionService;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Every Filament mutation of a booking session goes through here, and from here through
 * BookingSessionService, so credits, locks and capacity rules are never bypassed. Never add a
 * raw Create/Edit/Associate/Dissociate or a status text input to a booking-session table.
 */
final class BookingSessionActions
{
    /**
     * @param  Closure(): ?int  $bookingId  fixed booking (booking page); null means the form asks
     * @param  Closure(): ?int  $classSessionId  fixed class (class page); null means the form asks
     */
    public static function reserve(?Closure $bookingId = null, ?Closure $classSessionId = null): Action
    {
        $schema = [];

        if ($bookingId === null) {
            $schema[] = Select::make('booking_id')
                ->label(__('dashboard.resources.booking_sessions.fields.booking'))
                ->options(fn (): array => Booking::query()
                    ->with('user:id,fullname')
                    ->where('status', BookingStatusEnum::ACTIVE->value)
                    ->where('remaining_credits', '>', 0)
                    ->latest('id')
                    ->limit(200)
                    ->get()
                    ->mapWithKeys(fn (Booking $b): array => [$b->id => "#{$b->id} · " . ($b->user?->fullname ?? '—') . " ({$b->remaining_credits})"])
                    ->all())
                ->searchable()
                ->required();
        }

        if ($classSessionId === null) {
            $schema[] = self::classSessionSelect('class_session_id');
        }

        return Action::make('reserve')
            ->label(__('dashboard.resources.booking_sessions.actions.reserve'))
            ->icon('heroicon-o-plus')
            ->visible(fn (): bool => (bool) auth()->user()?->can('create', BookingSession::class))
            ->schema($schema)
            ->action(function (array $data) use ($bookingId, $classSessionId): void {
                self::run(function () use ($data, $bookingId, $classSessionId): void {
                    app(BookingSessionService::class)->reserve(
                        (int) ($bookingId !== null ? $bookingId() : $data['booking_id']),
                        (int) ($classSessionId !== null ? $classSessionId() : $data['class_session_id']),
                        byAdmin: true,
                    );
                }, 'reserved');
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancelReservation')
            ->label(__('dashboard.resources.booking_sessions.actions.cancel'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (BookingSession $record): bool => $record->isReserved() && (bool) auth()->user()?->can('cancel', $record))
            ->schema([
                Textarea::make('reason')->label(__('dashboard.resources.booking_sessions.fields.cancellation_reason'))->maxLength(500),
            ])
            ->action(function (BookingSession $record, array $data): void {
                self::run(fn () => app(BookingSessionService::class)->cancel(
                    $record->id,
                    auth()->user(),
                    adminOverride: true,
                    reason: $data['reason'] ?? null,
                ), 'cancelled');
            });
    }

    public static function attendance(string $status): Action
    {
        return Action::make($status === 'attended' ? 'markAttended' : 'markMissed')
            ->label(__('dashboard.resources.booking_sessions.actions.' . $status))
            ->icon($status === 'attended' ? 'heroicon-o-check-circle' : 'heroicon-o-minus-circle')
            ->color($status === 'attended' ? 'success' : 'warning')
            ->requiresConfirmation()
            ->visible(fn (BookingSession $record): bool => $record->isReserved() && (bool) auth()->user()?->can('markAttendance', $record))
            ->action(function (BookingSession $record) use ($status): void {
                self::run(fn () => app(BookingSessionService::class)->applyBatch(
                    $record->booking_id,
                    [['booking_session_id' => $record->id, 'status' => $status]],
                    auth()->user(),
                ), $status);
            });
    }

    public static function swap(): Action
    {
        return Action::make('swapClass')
            ->label(__('dashboard.resources.booking_sessions.actions.swap'))
            ->icon('heroicon-o-arrows-right-left')
            ->visible(fn (BookingSession $record): bool => $record->isReserved() && (bool) auth()->user()?->can('swap', $record))
            ->schema([self::classSessionSelect('new_class_session_id')])
            ->action(function (BookingSession $record, array $data): void {
                self::run(fn () => app(BookingSessionService::class)->applyBatch(
                    $record->booking_id,
                    [[
                        'booking_session_id' => $record->id,
                        'status' => 'swap',
                        'new_class_session_id' => (int) $data['new_class_session_id'],
                    ]],
                    auth()->user(),
                ), 'swapped');
            });
    }

    public static function delete(): DeleteAction
    {
        return DeleteAction::make()->using(function (BookingSession $record): bool {
            app(BookingSessionService::class)->deleteReservation($record);

            return true;
        });
    }

    public static function deleteBulk(): DeleteBulkAction
    {
        return DeleteBulkAction::make()->using(function (Collection $records): void {
            DB::transaction(fn () => $records->each(
                fn (BookingSession $record) => app(BookingSessionService::class)->deleteReservation($record),
            ));
        });
    }

    private static function classSessionSelect(string $name): Select
    {
        return Select::make($name)
            ->label(__('dashboard.resources.booking_sessions.fields.class_session'))
            ->options(fn (): array => ClassSession::query()
                ->where('status', ClassSessionStatusEnum::SCHEDULED->value)
                ->whereDate('date', '>=', now()->toDateString())
                ->orderBy('date')->orderBy('start_time')
                ->limit(200)
                ->get()
                ->mapWithKeys(fn (ClassSession $s): array => [$s->id => "{$s->date->format('Y-m-d')} " . Carbon::parse($s->start_time)->format('g:i A')])
                ->all())
            ->searchable()
            ->required();
    }

    private static function run(Closure $work, string $success): void
    {
        try {
            $work();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?? 'Invalid change.')->send();

            return;
        } catch (ModelNotFoundException) {
            Notification::make()->danger()->title('Booking session not found.')->send();

            return;
        }

        Notification::make()->success()->title(ucfirst($success) . '.')->send();
    }
}
