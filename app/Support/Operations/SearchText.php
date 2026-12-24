<?php

declare(strict_types=1);

namespace App\Support\Operations;

use Normalizer;

/** Panel search: ignores case, diacritics and the Arabic letter forms people mix when typing (أ/ا, ة/ه, ى/ي). */
final class SearchText
{
    public static function normalize(string $text): string
    {
        $text = Normalizer::normalize($text, Normalizer::FORM_KD) ?: $text;
        $text = (string) preg_replace(['/[\p{M}ـ]+/u', '/\s+/u'], ['', ' '], $text);

        return trim(strtr(mb_strtolower($text), ['ة' => 'ه', 'ى' => 'ي']));
    }

    /** Every word of the search must appear in the text. An empty search matches nothing. */
    public static function contains(string $text, string $search): bool
    {
        $words = array_filter(explode(' ', self::normalize($search)), fn (string $word): bool => $word !== '');
        $text = self::normalize($text);

        foreach ($words as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return $words !== [];
    }
}
