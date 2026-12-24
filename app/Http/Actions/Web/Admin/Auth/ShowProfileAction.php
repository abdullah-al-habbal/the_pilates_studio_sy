<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Auth;

use Illuminate\Http\Request;
use Illuminate\View\View;

final class ShowProfileAction
{
    public function __invoke(Request $request): View
    {
        return view('admin.operations.auth.profile', ['user' => $request->user()]);
    }
}
