<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WaitlistEntries;

use App\Enums\Waitlist\WaitlistEntryStatusEnum;
use App\Filament\Admin\Resources\WaitlistEntries\Pages\ListWaitlistEntries;
use App\Filament\Admin\Resources\WaitlistEntries\Pages\ViewWaitlistEntry;
use App\Filament\Admin\Resources\WaitlistEntries\Tables\WaitlistEntriesTable;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitlistService;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class WaitlistEntryResource extends Resource
{
    protected static ?string $model = WaitlistEntry::class;
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-queue-list';
    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('dashboard.resources.waitlist_entries.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('dashboard.resources.waitlist_entries.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('dashboard.resources.waitlist_entries.navigation');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('dashboard.navigation.groups.bookings');
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) WaitlistEntry::query()->live()->count();
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return WaitlistEntriesTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        $key = 'dashboard.resources.waitlist_entries.fields.';

        return $schema->columns(2)->components([
            TextEntry::make('user.fullname')->label(__($key . 'client')),
            TextEntry::make('user.phone_number')->label(__($key . 'phone')),
            TextEntry::make('class_title')
                ->label(__($key . 'class'))
                ->state(fn (WaitlistEntry $record): string => (string) $record->classSession?->class?->getTranslation('title', app()->getLocale(), false)),
            TextEntry::make('classSession.date')->label(__($key . 'date'))->date(),
            TextEntry::make('status')->label(__($key . 'status'))->badge()->formatStateUsing(fn (WaitlistEntryStatusEnum $state): string => $state->getLabel()),
            TextEntry::make('position')
                ->label(__($key . 'position'))
                ->state(fn (WaitlistEntry $record): string => (string) (app(WaitlistService::class)->positionOf($record) ?? '—')),
            TextEntry::make('joined_at')->label(__($key . 'joined'))->dateTime(),
            TextEntry::make('pendingOffer.expires_at')->label(__($key . 'offer_expires'))->dateTime()->placeholder('—'),
            TextEntry::make('addedByAdmin.fullname')->label(__($key . 'added_by_staff'))->placeholder('—'),
            TextEntry::make('resolved_at')->label(__($key . 'resolved'))->dateTime()->placeholder('—'),
        ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return ['index' => ListWaitlistEntries::route('/'), 'view' => ViewWaitlistEntry::route('/{record}')];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'classSession.class.category', 'pendingOffer']);
    }
}
