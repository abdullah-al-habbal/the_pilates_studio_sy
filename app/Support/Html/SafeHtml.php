<?php

declare(strict_types=1);

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Formatted text typed by staff, without anything that could run. */
final class SafeHtml
{
    public static function clean(string $html): string
    {
        $config = (new HtmlSanitizerConfig)->allowSafeElements()->allowRelativeLinks()->withMaxInputLength(200000);

        return (new HtmlSanitizer($config))->sanitize($html);
    }
}
