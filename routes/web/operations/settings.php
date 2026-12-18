<?php

// filePath: routes/web/operations/settings.php

declare(strict_types=1);

use App\Http\Actions\Web\Admin\Operations\Settings\ListAppSettingHistoryAction;
use App\Http\Actions\Web\Admin\Operations\Settings\ListAppSettingsAction;
use App\Http\Actions\Web\Admin\Operations\Settings\ShowAppSettingAction;
use App\Http\Actions\Web\Admin\Operations\Settings\UpdateAppSettingAction;
use Illuminate\Support\Facades\Route;

// Settings are predefined: there is no create or delete route on purpose.
Route::prefix('settings')->name('settings.')->group(function (): void {
    Route::get('/', ListAppSettingsAction::class)->name('index');
    Route::get('/{settingId}', ShowAppSettingAction::class)->name('show');
    Route::get('/{settingId}/history', ListAppSettingHistoryAction::class)->name('history');
    Route::put('/{settingId}', UpdateAppSettingAction::class)->name('update');
    Route::post('/{settingId}/image', UpdateAppSettingAction::class)->name('image');
});
