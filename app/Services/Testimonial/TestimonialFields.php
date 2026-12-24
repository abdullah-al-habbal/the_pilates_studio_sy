<?php

declare(strict_types=1);

namespace App\Services\Testimonial;

use App\Models\Testimonial;

/** Limits, languages and the version that tells whether another admin changed a testimonial meanwhile. */
final class TestimonialFields
{
    public const LOCALES = ['en', 'ar'];

    public const NAME_MAX = 100;

    public const ROLE_MAX = 100;

    public const QUOTE_MAX = 500;

    /** The order is left out: moving a testimonial must not clash with someone editing its words. */
    public static function version(Testimonial $testimonial): string
    {
        return hash('xxh128', (string) json_encode([
            $testimonial->getTranslations('name'),
            $testimonial->getTranslations('role'),
            $testimonial->getTranslations('quote'),
            $testimonial->avatar,
            $testimonial->rating,
            $testimonial->is_active,
        ]));
    }
}
