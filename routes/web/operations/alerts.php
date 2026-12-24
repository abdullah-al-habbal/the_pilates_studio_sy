<?php

declare(strict_types=1);

// filePath: routes/web/operations/alerts.php

use App\Http\Actions\Web\Admin\Operations\Alerts\DismissAlertsAction;
use App\Http\Actions\Web\Admin\Operations\Alerts\ListAlertsAction;
use App\Http\Actions\Web\Admin\Operations\Alerts\MarkAlertsReadAction;
use Illuminate\Support\Facades\Route;

Route::prefix('alerts')->name('alerts.')->group(function (): void {
    Route::get('/', ListAlertsAction::class)->name('index');
    Route::post('/read', MarkAlertsReadAction::class)->name('read');
    Route::delete('/', DismissAlertsAction::class)->name('clear');
    Route::delete('/{alertId}', DismissAlertsAction::class)->whereUuid('alertId')->name('dismiss');
});
