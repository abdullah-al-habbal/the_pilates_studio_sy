<?php

declare(strict_types=1);

namespace App\Services\AppSetting;

/**
 * Understands one line of opening hours, "Sun–Thu: 8AM–8PM", typed in English or Arabic.
 *
 * The line is stored in English (the mobile app already reads that text); the website shows it in the
 * visitor's language and gives search engines the real days. No day is assumed to be a weekday or weekend.
 *
 * Accepted: "Days: times". Days: Sun–Thu or Fri, Sat. Times: 8AM–8PM, 8:30–20:00, several separated by
 * commas, or Closed.
 */
final readonly class OpeningHours
{
    /** In week order, so a range like Fri–Mon can wrap. short English, full English, Arabic */
    private const DAYS = [
        ['Sun', 'Sunday', 'الأحد'],
        ['Mon', 'Monday', 'الإثنين'],
        ['Tue', 'Tuesday', 'الثلاثاء'],
        ['Wed', 'Wednesday', 'الأربعاء'],
        ['Thu', 'Thursday', 'الخميس'],
        ['Fri', 'Friday', 'الجمعة'],
        ['Sat', 'Saturday', 'السبت'],
    ];

    /**
     * @param  list<array{0: int, 1: int}>  $days  first and last day of each range
     * @param  list<array{0: int, 1: int}>  $times  minutes after midnight; empty = closed
     */
    private function __construct(private array $days, private array $times) {}

    /** Null when the text has another form. */
    public static function parse(string $text): ?self
    {
        $text = strtr(trim($text), array_combine(
            preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹—-،', -1, PREG_SPLIT_NO_EMPTY),
            [...range('0', '9'), ...range('0', '9'), '–', '–', ','],
        ));

        if (preg_match('/^([^\d:]+):\s*(.+)$/u', $text, $parts) !== 1) {
            return null;
        }

        $days = self::ranges($parts[1], self::day(...));
        $times = in_array(mb_strtolower(trim($parts[2])), ['closed', 'مغلق'], true) ? [] : self::ranges($parts[2], self::minutes(...));

        if ($days === null || $times === null) {
            return null;
        }

        foreach ($times as [$opens, $closes]) {
            if ($opens === $closes) {
                return null;
            }
        }

        return new self($days, $times);
    }

    /** The line in one language; text of another form is returned as it is. */
    public static function display(string $text, string $locale): string
    {
        return self::parse($text)?->toText($locale) ?? $text;
    }

    public function toText(string $locale): string
    {
        $arabic = $locale === 'ar';
        $range = fn (callable $format): callable => fn (array $pair): string => $pair[0] === $pair[1]
            ? $format($pair[0])
            : $format($pair[0]) . '–' . $format($pair[1]);

        $day = fn (int $index): string => self::DAYS[$index][$arabic ? 2 : 0];
        $time = function (int $minutes) use ($arabic): string {
            $hour = intdiv($minutes, 60) % 24;
            $text = (string) ($hour % 12 ?: 12) . ($minutes % 60 === 0 ? '' : sprintf(':%02d', $minutes % 60));

            return $text . ($arabic ? ($hour < 12 ? ' ص' : ' م') : ($hour < 12 ? 'AM' : 'PM'));
        };
        $comma = $arabic ? '، ' : ', ';

        return implode($comma, array_map($range($day), $this->days)) . ': '
            . ($this->times === [] ? ($arabic ? 'مغلق' : 'Closed') : implode($comma, array_map($range($time), $this->times)));
    }

    /** @return list<array<string, mixed>> schema.org OpeningHoursSpecification; empty when closed */
    public function toSchema(): array
    {
        $days = [];

        foreach ($this->days as [$first, $last]) {
            for ($day = $first; ; $day = ($day + 1) % 7) {
                $days[] = self::DAYS[$day][1];

                if ($day === $last) {
                    break;
                }
            }
        }

        $clock = fn (int $minutes): string => sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);

        return array_map(fn (array $time): array => [
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => array_values(array_unique($days)),
            'opens' => $clock($time[0]),
            'closes' => $clock($time[1]),
        ], $this->times);
    }

    /**
     * @param  callable(string): ?int  $read
     *
     * @return list<array{0: int, 1: int}>|null
     */
    private static function ranges(string $text, callable $read): ?array
    {
        $ranges = [];

        foreach (explode(',', $text) as $part) {
            $ends = array_map($read, array_map(trim(...), explode('–', $part)));

            if (count($ends) > 2 || in_array(null, $ends, true)) {
                return null;
            }

            $ranges[] = [$ends[0], $ends[1] ?? $ends[0]];
        }

        return $ranges;
    }

    private static function day(string $text): ?int
    {
        $plain = fn (string $name): string => strtr(mb_strtolower($name), ['أ' => 'ا', 'إ' => 'ا']);

        foreach (self::DAYS as $index => $names) {
            if (in_array($plain($text), array_map($plain, $names), true)) {
                return $index;
            }
        }

        return null;
    }

    private static function minutes(string $text): ?int
    {
        if (preg_match('/^(\d{1,2})(?::([0-5]\d))?\s*(am|pm|ص|م)?$/iu', $text, $parts) !== 1) {
            return null;
        }

        $hour = (int) $parts[1];
        $half = mb_strtolower($parts[3] ?? '');
        $minutes = (int) ($parts[2] ?? 0);

        if ($half === '') {
            // "8–8" could mean anything: without AM/PM the minutes must be written (24-hour clock).
            return ($parts[2] ?? '') !== '' && $hour <= 23 ? $hour * 60 + $minutes : null;
        }

        return $hour >= 1 && $hour <= 12
            ? ($hour % 12 + (in_array($half, ['pm', 'م'], true) ? 12 : 0)) * 60 + $minutes
            : null;
    }
}
