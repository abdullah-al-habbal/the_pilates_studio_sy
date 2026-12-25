<?php

declare(strict_types=1);

use App\Http\Actions\Web\Admin\Operations\Schedule\AddNewWalkInAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\AddToWaitlistAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\AddWalkInsAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\AssignWaitlistSeatAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\GetSessionWaitlistAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\ListDailySessionsAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\ListPeopleAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\ListScheduledDaysAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\RemoveFromWaitlistAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\ShowSessionAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\UpdateAttendanceAction;
use App\Http\Actions\Web\Admin\Operations\Schedule\UpdateSessionCapacityAction;
use Illuminate\Support\Facades\Route;

Route::prefix('schedule')->name('schedule.')->group(function (): void {
    Route::get('/', ListDailySessionsAction::class)->name('index');
    Route::get('/days', ListScheduledDaysAction::class)->name('days');
    Route::prefix('{sessionId}')->whereNumber('sessionId')->group(function (): void {
        Route::get('/', ShowSessionAction::class)->name('show');
        Route::post('/attendance/{bookingSessionId}', UpdateAttendanceAction::class)->whereNumber('bookingSessionId')->name('attendance');
        Route::post('/capacity', UpdateSessionCapacityAction::class)->name('capacity');
        Route::get('/people', ListPeopleAction::class)->name('people');
        Route::post('/walk-ins', AddWalkInsAction::class)->name('walk-ins.store');
        Route::post('/walk-ins/new', AddNewWalkInAction::class)->name('walk-ins.new');
        Route::get('/waitlist', GetSessionWaitlistAction::class)->name('waitlist.index');
        Route::post('/waitlist', AddToWaitlistAction::class)->name('waitlist.store');
        Route::post('/waitlist/assign', AssignWaitlistSeatAction::class)->name('waitlist.assign');
        Route::delete('/waitlist/{entryId}', RemoveFromWaitlistAction::class)->whereNumber('entryId')->name('waitlist.destroy');
    });
});
