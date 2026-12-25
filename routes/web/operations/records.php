<?php

declare(strict_types=1);

// filePath: routes/web/operations/records.php

use App\Http\Actions\Web\Admin\Operations\Records\ListRecordsAction;
use App\Http\Actions\Web\Admin\Operations\Records\LookupRecordsAction;
use App\Http\Actions\Web\Admin\Operations\Records\RunRecordAction;
use App\Http\Actions\Web\Admin\Operations\Records\SaveRecordAction;
use App\Http\Actions\Web\Admin\Operations\Records\ShowRecordAction;
use Illuminate\Support\Facades\Route;

Route::prefix('records/{screen}')->name('records.')->group(function (): void {
    Route::get('/', ListRecordsAction::class)->name('index');
    Route::get('/new', ShowRecordAction::class)->name('new');
    Route::get('/lookup/{lookup}', LookupRecordsAction::class)->name('lookup');
    Route::post('/', SaveRecordAction::class)->name('store');
    Route::post('/bulk/{action}', RunRecordAction::class)->name('bulk');
    Route::get('/{recordId}', ShowRecordAction::class)->whereNumber('recordId')->name('show');
    Route::post('/{recordId}', SaveRecordAction::class)->whereNumber('recordId')->name('update');
    Route::post('/{recordId}/{action}', RunRecordAction::class)->whereNumber('recordId')->name('action');
});
