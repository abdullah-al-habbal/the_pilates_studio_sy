<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ShowLoginAction
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        // Someone signed in without access still sees the form, so that they can use another account.
        return $request->user()?->canAccessOperations()
            ? redirect()->route('admin.operations.index')
            : view('admin.operations.auth.login');
    }
}
