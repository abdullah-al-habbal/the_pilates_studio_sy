<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\WaitlistEntries\Pages;

use App\Filament\Admin\Resources\WaitlistEntries\WaitlistEntryResource;
use Filament\Resources\Pages\ListRecords;

final class ListWaitlistEntries extends ListRecords
{
    protected static string $resource = WaitlistEntryResource::class;
}
