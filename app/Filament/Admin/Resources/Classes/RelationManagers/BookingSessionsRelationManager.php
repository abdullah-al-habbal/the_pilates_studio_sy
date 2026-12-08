<?php

declare(strict_types=1);

// filePath: app/Filament/Admin/Resources/Classes/RelationManagers/BookingSessionsRelationManager.php

namespace App\Filament\Admin\Resources\Classes\RelationManagers;

use App\Filament\Admin\Support\BookingSessionActions;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BookingSessionsRelationManager extends RelationManager
{
    protected static string $relationship = 'bookingSessions';

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('booking.id')
                    ->label('Booking'),
                TextEntry::make('status'),
                TextEntry::make('cancelled_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('created_at')
                    ->dateTime()
                    ->placeholder('-'),
                TextEntry::make('updated_at')
                    ->dateTime()
                    ->placeholder('-'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('status')
            ->columns([
                TextColumn::make('booking.id')
                    ->searchable(),
                TextColumn::make('status')
                    ->searchable(),
                TextColumn::make('cancelled_at')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([])
            ->headerActions([
                BookingSessionActions::reserve(classSessionId: fn (): int => $this->getOwnerRecord()->id),
            ])
            ->recordActions([
                ViewAction::make(),
                BookingSessionActions::attendance('attended'),
                BookingSessionActions::attendance('missed'),
                BookingSessionActions::cancel(),
                BookingSessionActions::delete(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BookingSessionActions::deleteBulk(),
                ]),
            ]);
    }
}
