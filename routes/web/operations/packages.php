<?php

declare(strict_types=1);

use App\Http\Actions\Web\Admin\Operations\AssignPackageAction;
use App\Http\Actions\Web\Admin\Operations\GetPackagesAction;
use Illuminate\Support\Facades\Route;

Route::prefix('packages')->name('packages.')->group(function (): void {
    Route::get('/', GetPackagesAction::class)->name('index');
    Route::post('/{packageId}/assign', AssignPackageAction::class)->name('assign');
});
