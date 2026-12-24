<?php

declare(strict_types=1);

namespace App\Http\Actions\Web\Admin\Auth;

use App\Services\Auth\AdminAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final readonly class LogoutAction
{
    public function __construct(
        private AdminAuthService $auth,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $locale = $request->session()->get('locale');

        $this->auth->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // The sign-in page stays in the language the person was working in.
        if ($locale !== null) {
            $request->session()->put('locale', $locale);
        }

        return redirect()->route('login');
    }
}
