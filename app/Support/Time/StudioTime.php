<?php

declare(strict_types=1);

namespace App\Support\Time;

use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Single source of truth for "studio wall-clock" time.
 *
 * Class sessions store `date` and `start_time`/`end_time` as local studio time, while the
 * application timezone stays UTC for timestamps and finance data.
 */
final class StudioTime
{
    public static function timezone(): string
    {
        return (string) config('app.studio_timezone', 'Asia/Damascus');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    /**
     * Last instant of the studio day on which a package of $days days stops being valid,
     * expressed in the application timezone so it is stored consistently.
     */
    public static function validUntil(int $days): Carbon
    {
        return Carbon::instance(self::now()->addDays($days)->endOfDay())->setTimezone(config('app.timezone'));
    }

    /** The same instant on the studio clock, for showing a stored timestamp. */
    public static function local(\DateTimeInterface $instant): CarbonImmutable
    {
        return CarbonImmutable::instance($instant)->setTimezone(self::timezone());
    }

    /** An instant typed on the studio clock, in the application timezone so that it can be stored. */
    public static function parse(string $typed): Carbon
    {
        return Carbon::parse($typed, self::timezone())->setTimezone(config('app.timezone'));
    }

    /** A day as staff read it: 25 Dec 2026. In the browser: dateText() and dateTimeText() of shared/format.js. */
    public static function dateText(?\DateTimeInterface $date): string
    {
        return $date === null ? '—' : CarbonImmutable::instance($date)->locale(app()->getLocale())->translatedFormat('j M Y');
    }

    /** A stored instant on the studio clock: 25 Dec 2026, 9:05 AM. */
    public static function dateTimeText(?\DateTimeInterface $instant): string
    {
        if ($instant === null) {
            return '—';
        }
        $local = self::local($instant);

        return self::dateText($local) . (app()->getLocale() === 'ar' ? '، ' : ', ') . self::inOrder($local->format('g:i A'));
    }

    /** A stored `H:i:s` as staff read it: 9:05 AM. */
    public static function clock(string $time): string
    {
        return CarbonImmutable::parse($time)->format('g:i A');
    }

    public static function range(string $from, string $to): string
    {
        return self::inOrder(self::clock($from) . ' – ' . self::clock($to));
    }

    /** Keeps "5:48 AM" and "12.00 USD" in this order inside Arabic text, which would turn them around. */
    public static function inOrder(string $text): string
    {
        return app()->getLocale() === 'ar' ? "\u{2066}{$text}\u{2069}" : $text;
    }

    /**
     * Combine a date and a `H:i[:s]` time into an instant in the studio timezone.
     */
    public static function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($date . ' ' . $time, self::timezone());
    }
}
