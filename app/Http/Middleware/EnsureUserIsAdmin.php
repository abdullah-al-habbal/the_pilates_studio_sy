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
        // Asked on every request: a deactivated admin loses access at once, not when the session ends.
        if (! $request->user()?->canAccessOperations()) {
            abort(403, 'Unauthorized. Admin access required.');
        }

        return $next($request);
    }
}
