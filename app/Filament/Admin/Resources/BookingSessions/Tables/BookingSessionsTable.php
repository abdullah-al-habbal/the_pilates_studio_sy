<?php

// filePath: app/Filament/Admin/Resources/BookingSessions/Tables/BookingSessionsTable.php

namespace App\Filament\Admin\Resources\BookingSessions\Tables;

use App\Enums\BookingSessionStatusEnum;
use App\Filament\Admin\Support\BookingSessionActions;
use App\Models\ClassSession;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class BookingSessionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label(__('dashboard.resources.booking_sessions.fields.id'))
                    ->sortable()
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('booking.id')
                    ->label(__('dashboard.resources.booking_sessions.fields.booking_id'))
                    ->sortable()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas(
                            'booking',
                            fn ($q) => $q->where('id', 'like', "%{$search}%"),
                        );
                    })
                    ->toggleable(),

                TextColumn::make('booking.user.fullname')
                    ->label(__('dashboard.resources.booking_sessions.fields.user'))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas(
                            'booking.user',
                            fn ($q) => $q->where('fullname', 'like', "%{$search}%"),
                        );
                    })
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        return $query->orderBy(
                            User::select('fullname')
                                ->join('bookings', 'users.id', '=', 'bookings.user_id')
                                ->whereColumn('bookings.id', 'booking_sessions.booking_id')
                                ->limit(1),
                            $direction,
                        );
                    })
                    ->toggleable(),

                TextColumn::make('classSession.class.title')
                    ->label(__('dashboard.resources.booking_sessions.fields.class'))
                    ->state(function ($record) {
                        if (! $record->classSession || ! $record->classSession->class) {
                            return '—';
                        }

                        return $record->classSession->class->getTranslation('title', app()->getLocale());
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $locale = app()->getLocale();

                        return $query->whereHas('classSession.class', function ($q) use ($search, $locale) {
                            $q->whereRaw("JSON_EXTRACT(title, '$.{$locale}') LIKE ?", ["%{$search}%"]);
                        });
                    })
                    ->toggleable(),

                TextColumn::make('classSession.class.category.name')
                    ->label(__('dashboard.resources.booking_sessions.fields.category'))
                    ->state(fn ($record) => $record->classSession?->class?->category?->getTranslation('name', app()->getLocale(), false)
                        ?: $record->classSession?->class?->category?->getTranslation('name', 'en', false)
                        ?: '—')
                    ->badge()
                    ->toggleable(),

                TextColumn::make('classSession.date')
                    ->label(__('dashboard.resources.booking_sessions.fields.date'))
                    ->date('M d, Y')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('classSession.start_time')
                    ->label(__('dashboard.resources.booking_sessions.fields.start_time'))
                    ->time('g:i A')
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('dashboard.resources.booking_sessions.fields.status'))
                    ->badge()
                    ->color(fn (BookingSessionStatusEnum $state): string => $state->getColor())
                    ->icon(fn (BookingSessionStatusEnum $state): ?string => $state->getIcon())
                    ->formatStateUsing(fn (BookingSessionStatusEnum $state): string => $state->getLabel())
                    ->sortable()
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('cancelled_at')
                    ->label(__('dashboard.resources.booking_sessions.fields.cancelled_at'))
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->placeholder('—')
                    ->color(fn ($state): string => $state ? 'danger' : 'success')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label(__('dashboard.resources.booking_sessions.fields.created_at'))
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('updated_at')
                    ->label(__('dashboard.resources.booking_sessions.fields.updated_at'))
                    ->dateTime('M d, Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('dashboard.resources.booking_sessions.fields.status'))
                    ->options(BookingSessionStatusEnum::options())
                    ->multiple()
                    ->searchable()
                    ->preload(),

                SelectFilter::make('booking_id')
                    ->label(__('dashboard.resources.booking_sessions.fields.booking'))
                    ->relationship('booking', 'id')
                    ->searchable()
                    ->preload()
                    ->multiple()
                    ->optionsLimit(50),

                SelectFilter::make('class_session_id')
                    ->label(__('dashboard.resources.booking_sessions.fields.class_session'))
                    ->options(function () {
                        $locale = app()->getLocale();

                        return ClassSession::query()
                            ->with('class')
                            ->whereHas('class')
                            ->get()
                            ->mapWithKeys(function (ClassSession $session) use ($locale) {
                                $classTitle = $session->class?->getTranslation('title', $locale);

                                return [
                                    $session->id => $classTitle . ' - ' .
                                        $session->date->format('M d, Y') . ' ' .
                                        Carbon::parse($session->start_time)->format('g:i A'),
                                ];
                            })
                            ->toArray();
                    })
                    ->searchable()
                    ->multiple()
                    ->preload()
                    ->optionsLimit(50),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label(__('dashboard.actions.view')),
                BookingSessionActions::attendance('attended'),
                BookingSessionActions::attendance('missed'),
                BookingSessionActions::swap(),
                BookingSessionActions::cancel(),
                BookingSessionActions::delete(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BookingSessionActions::deleteBulk()
                        ->label(__('dashboard.actions.delete_selected')),
                ]),
            ])
            ->emptyStateHeading(__('dashboard.resources.booking_sessions.empty_state.heading'))
            ->emptyStateDescription(__('dashboard.resources.booking_sessions.empty_state.description'))
            ->emptyStateIcon('heroicon-o-ticket')
            ->defaultSort('created_at', 'desc');
    }
}
