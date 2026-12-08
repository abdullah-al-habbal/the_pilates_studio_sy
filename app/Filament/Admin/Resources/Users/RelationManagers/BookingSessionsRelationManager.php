<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\RelationManagers;

use App\Enums\UserRoleEnum;
use App\Filament\Admin\Resources\Users\RelationManagers\Concerns\RestrictsByUserRole;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BookingSessionsRelationManager extends RelationManager
{
    use RestrictsByUserRole;

    protected static array $allowedOwnerRoles = [UserRoleEnum::CUSTOMER->value];

    protected static string $relationship = 'bookingSessions';

    protected static ?string $title = 'Class Sessions';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('classSession.class:id,title'))
            ->columns([
                TextColumn::make('classSession.class.title')
                    ->label('Class'),
                TextColumn::make('classSession.date')
                    ->label('Date')
                    ->date(),
                TextColumn::make('classSession.start_time')
                    ->label('Start')
                    ->time('g:i A'),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('attendance_status')
                    ->badge()
                    ->color(fn ($state) => match ($state?->value ?? $state) {
                        'attended' => 'success',
                        'missed' => 'danger',
                        default => 'gray',
                    }),
            ]);
    }
}
