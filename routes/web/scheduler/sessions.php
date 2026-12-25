<?php

// filePath: routes/web/scheduler/sessions.php
declare(strict_types=1);

use App\Http\Actions\Web\Admin\Operations\Schedule\UpdateAttendanceAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\UpdateSessionCapacityAction;
use App\Http\Actions\Web\Admin\Scheduler\GetDailySessionsAction;
use App\Http\Actions\Web\Admin\Scheduler\GetSessionDetailsAction;
use App\Http\Actions\Web\Admin\Scheduler\GetSessionsDaysInMonthAction;
use Illuminate\Support\Facades\Route;

Route::prefix('sessions')->name('sessions.')->group(function (): void {
    Route::get('/', GetDailySessionsAction::class)->name('index');
    Route::get('/days-in-month', GetSessionsDaysInMonthAction::class)->name('days-in-month');
    Route::get('/{sessionId}', GetSessionDetailsAction::class)->name('show');
    Route::post('/{sessionId}/attendance/{bookingSessionId}', UpdateAttendanceAction::class)->name('attendance');
    Route::post('/{sessionId}/capacity', UpdateSessionCapacityAction::class)->name('capacity');
});
