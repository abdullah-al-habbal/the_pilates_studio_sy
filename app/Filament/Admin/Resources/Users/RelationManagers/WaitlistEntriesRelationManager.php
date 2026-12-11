<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users\RelationManagers;

use App\Enums\UserRoleEnum;
use App\Filament\Admin\Resources\Users\RelationManagers\Concerns\RestrictsByUserRole;
use App\Filament\Admin\Resources\WaitlistEntries\Tables\WaitlistEntriesTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

final class WaitlistEntriesRelationManager extends RelationManager
{
    use RestrictsByUserRole;

    protected static array $allowedOwnerRoles = [UserRoleEnum::CUSTOMER->value];
    protected static string $relationship = 'waitlistEntries';
    protected static ?string $title = null;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('dashboard.resources.waitlist_entries.plural');
    }

    public function table(Table $table): Table
    {
        return WaitlistEntriesTable::configure($table);
    }
}
