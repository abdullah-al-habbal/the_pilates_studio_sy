<?php

// filePath: routes/web/operations/clients.php
declare(strict_types=1);

use App\Http\Actions\Web\Admin\Client\ClientDetailsAction;
use App\Http\Actions\Web\Admin\Client\ClientWaitlistsAction;
use App\Http\Actions\Web\Admin\Operations\CheckClientContactAction;
use App\Http\Actions\Web\Admin\Operations\CreateClientAction;
use App\Http\Actions\Web\Admin\Operations\GetClientsAction;
use Illuminate\Support\Facades\Route;

Route::prefix('clients')->name('clients.')->group(function (): void {
    Route::get('/', GetClientsAction::class)->name('index');
    Route::post('/', CreateClientAction::class)->name('store');
    Route::get('/contact', CheckClientContactAction::class)->name('contact');
    Route::get('/{userId}/details', ClientDetailsAction::class)->name('details');
    Route::get('/{userId}/waitlists', ClientWaitlistsAction::class)->name('waitlists');
});
