<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Repositories\Eloquent\Language\LanguageEloquentRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mobile API: answer in the language named by the `x-locale` header when it is an active language.
 *
 * Header only, on purpose: token requests have no session, and a request without the header keeps
 * the app's configured locale, exactly as before this middleware existed. The web group uses
 * SetLocaleMiddleware (session, then header, then the default language) instead.
 */
class SetApiLocaleFromHeaderMiddleware
{
    public function __construct(
        private readonly LanguageEloquentRepository $languageRepository,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->header('x-locale');

        if (is_string($locale) && $locale !== '' && $this->languageRepository->existsActiveByCode($locale)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
