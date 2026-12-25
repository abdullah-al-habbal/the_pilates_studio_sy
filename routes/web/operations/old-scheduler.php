<?php

declare(strict_types=1);

use App\Http\Actions\Web\Admin\Operations\Schedule\OpenOldSchedulerAddressAction;
use Illuminate\Support\Facades\Route;

// The scheduler had a panel of its own until 2026-12-25. Bookmarks, stored alerts and old emails lead to the same place.
Route::get('/admin/scheduler/{path?}', OpenOldSchedulerAddressAction::class)
    ->where('path', '.*')
    ->middleware(['web', 'auth', 'auth.session', 'freeze.user', 'role.admin']);
