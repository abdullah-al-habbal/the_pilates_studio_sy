<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\AppSettings\Pages;

use App\Filament\Admin\Resources\AppSettings\AppSettingResource;
use Filament\Resources\Pages\ListRecords;
use LaraZeus\SpatieTranslatable\Resources\Pages\ListRecords\Concerns\Translatable;

class ListAppSettings extends ListRecords
{
    use Translatable;

    protected static string $resource = AppSettingResource::class;
}
