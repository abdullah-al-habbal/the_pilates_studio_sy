<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AppSettings\Pages;

use App\Filament\Admin\Resources\AppSettings\AppSettingResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ViewRecord\Concerns\Translatable;

class ViewAppSetting extends ViewRecord
{
    use Translatable;

    protected static string $resource = AppSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
            Action::make('openInOperations')
                ->label(__('dashboard.operations_ui.settings.edit_in_operations'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(route('admin.operations.index') . '#settings'),
        ];
    }
}
