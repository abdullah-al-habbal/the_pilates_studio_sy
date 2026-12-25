<?php

// filePath: routes/web/operations/index.php
declare(strict_types=1);
use App\Http\Actions\Web\Admin\Operations\OperationsIndexAction;
use Illuminate\Support\Facades\Route;

Route::prefix('admin/operations')
    ->middleware(['web', 'auth', 'auth.session', 'freeze.user', 'role.admin'])
    ->name('admin.operations.')
    ->group(function (): void {
        Route::get('/', OperationsIndexAction::class)->name('index');
        require __DIR__ . '/packages.php';
        require __DIR__ . '/store.php';
        require __DIR__ . '/finance.php';
        require __DIR__ . '/clients.php';
        require __DIR__ . '/notifications.php';
        require __DIR__ . '/bookings.php';
        require __DIR__ . '/approvals.php';
        require __DIR__ . '/classes.php';
        require __DIR__ . '/schedule.php';
        require __DIR__ . '/settings.php';
        require __DIR__ . '/testimonials.php';
        require __DIR__ . '/records.php';
        require __DIR__ . '/insights.php';
        require __DIR__ . '/alerts.php';
    });
