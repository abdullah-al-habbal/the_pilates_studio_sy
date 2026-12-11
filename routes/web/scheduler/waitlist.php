<?php

// filePath: routes/web/scheduler/waitlist.php

declare(strict_types=1);

use App\Http\Actions\Web\Admin\Scheduler\Waitlist\AddToWaitlistAction;
use App\Http\Actions\Web\Admin\Scheduler\Waitlist\AssignWaitlistSeatAction;
use App\Http\Actions\Web\Admin\Scheduler\Waitlist\GetSessionWaitlistAction;
use App\Http\Actions\Web\Admin\Scheduler\Waitlist\RemoveFromWaitlistAction;
use Illuminate\Support\Facades\Route;

Route::prefix('sessions/{sessionId}/waitlist')
    ->whereNumber('sessionId')
    ->name('waitlist.')
    ->group(function (): void {
        Route::get('/', GetSessionWaitlistAction::class)->name('index');
        Route::post('/', AddToWaitlistAction::class)->name('store');
        Route::post('/assign', AssignWaitlistSeatAction::class)->name('assign');
        Route::delete('/{entryId}', RemoveFromWaitlistAction::class)->whereNumber('entryId')->name('destroy');
    });
