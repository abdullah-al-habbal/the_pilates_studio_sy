<?php

declare(strict_types=1);

namespace App\Actions\V1\Locale;

use App\Services\Language\LanguageService;
use Illuminate\Http\RedirectResponse;

final readonly class SwitchLocaleAction
{
    public function __construct(
        private LanguageService $languageService,
    ) {}

    public function __invoke(string $code): RedirectResponse
    {
        if ($this->languageService->isValidLocale($code)) {
            session(['locale' => $code]);

            // Also by itself: a request that started before this one writes its own copy of the session back when it
            // ends, with the old language in it.
            return redirect()->back()->withCookie(cookie()->forever('locale', $code));
        }

        return redirect()->back();
    }
}
