<?php

namespace App\Filament\Admin\Resources\Users;

use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\Pages\ViewUser;
use App\Filament\Admin\Resources\Users\RelationManagers\BookingSessionsRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\BookingsRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\ExpensesRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\MerchandiseOrdersRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\NotificationsRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\RefundsRelationManager;
use App\Filament\Admin\Resources\Users\RelationManagers\WaitlistEntriesRelationManager;
use App\Filament\Admin\Resources\Users\Schemas\UserForm;
use App\Filament\Admin\Resources\Users\Schemas\UserInfolist;
use App\Filament\Admin\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'fullname';

    public static function getNavigationGroup(): string
    {
        return __('dashboard.navigation.groups.users');
    }

    public static function getNavigationLabel(): string
    {
        return __('dashboard.navigation.resources.users');
    }

    public static function getRecordTitle(?Model $record): string
    {
        return $record?->fullname ?? static::getModelLabel();
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'primary';
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return UserInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            BookingsRelationManager::class,
            BookingSessionsRelationManager::class,
            MerchandiseOrdersRelationManager::class,
            RefundsRelationManager::class,
            NotificationsRelationManager::class,
            WaitlistEntriesRelationManager::class,
            ExpensesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'view' => ViewUser::route('/{record}'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }
}
