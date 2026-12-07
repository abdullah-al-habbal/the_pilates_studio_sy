<?php

declare(strict_types=1);

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The public landing page cannot render until its required app settings exist.
 * Answers 503 and names every missing setting so the fix is obvious from the log or debug page.
 */
class LandingNotConfiguredException extends HttpException
{
    /** @param  list<string>  $missingSettings */
    public function __construct(public readonly array $missingSettings)
    {
        parent::__construct(
            503,
            'Landing page is not configured: missing required app setting(s) ['
            . implode(', ', $missingSettings)
            . ']. Set them in the app settings before serving the landing page.',
        );
    }

    /** @param  list<string>  $missingSettings */
    public static function forSettings(array $missingSettings): self
    {
        return new self($missingSettings);
    }
}
