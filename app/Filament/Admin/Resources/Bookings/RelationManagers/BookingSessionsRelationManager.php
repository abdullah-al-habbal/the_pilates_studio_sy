<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Bookings\RelationManagers;

use App\Enums\BookingSessionStatusEnum;
use App\Filament\Admin\Support\BookingSessionActions;
use Filament\Actions\BulkActionGroup;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BookingSessionsRelationManager extends RelationManager
{
    protected static string $relationship = 'bookingSessions';

    protected static ?string $recordTitleAttribute = 'id';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('classSession'))
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),

                TextColumn::make('classSession.date')
                    ->label(__('dashboard.resources.booking_sessions.fields.class_session'))
                    ->date('M d, Y')
                    ->sortable(),

                TextColumn::make('classSession.start_time')
                    ->label('Start')
                    ->time('g:i A'),

                TextColumn::make('status')
                    ->label(__('dashboard.resources.booking_sessions.fields.status'))
                    ->badge()
                    ->color(fn (BookingSessionStatusEnum $state): string => $state->getColor())
                    ->icon(fn (BookingSessionStatusEnum $state): ?string => $state->getIcon())
                    ->formatStateUsing(fn (BookingSessionStatusEnum $state): string => $state->getLabel()),

                TextColumn::make('cancelled_at')
                    ->label(__('dashboard.resources.booking_sessions.fields.cancelled_at'))
                    ->dateTime()
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('dashboard.resources.booking_sessions.fields.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(BookingSessionStatusEnum::options()),
            ])
            ->headerActions([
                BookingSessionActions::reserve(bookingId: fn (): int => $this->getOwnerRecord()->id),
            ])
            ->recordActions([
                BookingSessionActions::attendance('attended'),
                BookingSessionActions::attendance('missed'),
                BookingSessionActions::swap(),
                BookingSessionActions::cancel(),
                BookingSessionActions::delete(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BookingSessionActions::deleteBulk(),
                ]),
            ])
            ->emptyStateHeading(__('dashboard.resources.booking_sessions.empty_state.heading'))
            ->emptyStateIcon('heroicon-o-calendar');
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('dashboard.resources.booking_sessions.plural');
    }
}
