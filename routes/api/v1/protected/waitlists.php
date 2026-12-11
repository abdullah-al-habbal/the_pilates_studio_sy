<?php

// filePath: routes/api/v1/protected/waitlists.php

declare(strict_types=1);

use App\Actions\V1\Waitlist\AcceptWaitlistOfferAction;
use App\Actions\V1\Waitlist\DeclineWaitlistOfferAction;
use App\Actions\V1\Waitlist\JoinWaitlistAction;
use App\Actions\V1\Waitlist\LeaveWaitlistAction;
use App\Actions\V1\Waitlist\ListWaitlistsAction;
use App\Actions\V1\Waitlist\ShowWaitlistEntryAction;
use Illuminate\Support\Facades\Route;

Route::prefix('waitlists')->name('waitlists.')->group(function () {
    Route::get('/', ListWaitlistsAction::class)->name('index');
    Route::post('/', JoinWaitlistAction::class)->name('join');
    Route::post('{id}/accept', AcceptWaitlistOfferAction::class)->whereNumber('id')->name('accept');
    Route::post('{id}/decline', DeclineWaitlistOfferAction::class)->whereNumber('id')->name('decline');
    Route::get('{id}', ShowWaitlistEntryAction::class)->whereNumber('id')->name('show');
    Route::delete('{id}', LeaveWaitlistAction::class)->whereNumber('id')->name('leave');
});
