<?php

// filePath: routes/web/scheduler/walkin.php

declare(strict_types=1);
use App\Http\Actions\Web\Admin\Operations\CheckClientContactAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\AddNewWalkInAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\AddWalkInsAction;
use Illuminate\Support\Facades\Route;

Route::get('/walkin/validate', CheckClientContactAction::class)->name('walkin.validate');
Route::prefix('sessions/{sessionId}/walkin')->name('walkin.')->group(function (): void {
    Route::post('/existing', AddWalkInsAction::class)->name('existing');
    Route::post('/new', AddNewWalkInAction::class)->name('new');
});
