<?php

declare(strict_types=1);

// filePath: routes/web/operations/insights.php

use App\Http\Actions\Web\Admin\Operations\Insights\ShowOverviewAction;
use App\Http\Actions\Web\Admin\Operations\Insights\ShowReportAction;
use Illuminate\Support\Facades\Route;

Route::prefix('insights')->name('insights.')->group(function (): void {
    Route::get('/overview', ShowOverviewAction::class)->name('overview');
    Route::get('/report', ShowReportAction::class)->middleware('can:finance.view-reports')->name('report');
});
