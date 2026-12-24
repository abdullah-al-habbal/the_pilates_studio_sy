<?php

declare(strict_types=1);

// filePath: routes/web/auth.php

use App\Http\Actions\Web\Admin\Auth\LoginAction;
use App\Http\Actions\Web\Admin\Auth\LogoutAction;
use App\Http\Actions\Web\Admin\Auth\ShowLoginAction;
use App\Http\Actions\Web\Admin\Auth\ShowProfileAction;
use App\Http\Actions\Web\Admin\Auth\UpdateProfileAction;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function (): void {
    Route::redirect('/', '/admin/operations');

    // The name `login` is where Laravel sends visitors who are not signed in.
    Route::get('/login', ShowLoginAction::class)->name('login');
    Route::post('/login', LoginAction::class)->name('admin.login');
    // Not behind `role.admin`: someone who has just lost their access must still be able to leave.
    Route::post('/logout', LogoutAction::class)->middleware('auth')->name('admin.logout');

    Route::middleware(['auth', 'auth.session', 'freeze.user', 'role.admin'])->group(function (): void {
        Route::get('/profile', ShowProfileAction::class)->name('admin.profile');
        Route::put('/profile', UpdateProfileAction::class)->name('admin.profile.update');
    });
});
