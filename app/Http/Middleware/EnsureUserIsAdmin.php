<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Same rule as User::canAccessPanel(): a deactivated admin loses access at once, not when the session ends.
        if (! $user?->isAdmin() || ! $user->isActive()) {
            abort(403, 'Unauthorized. Admin access required.');
        }

        return $next($request);
    }
}
