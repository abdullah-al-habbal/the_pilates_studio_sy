<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\AppSetting\OpeningHours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OpeningHoursTest extends TestCase
{
    /** @return array<string, array{string, string, string}> */
    public static function lines(): array
    {
        return [
            'range' => ['Sun–Thu: 8AM–8PM', 'Sun–Thu: 8AM–8PM', 'الأحد–الخميس: 8 ص–8 م'],
            'hyphens, spaces, full names' => ['sunday - thursday :  8 am - 8 pm', 'Sun–Thu: 8AM–8PM', 'الأحد–الخميس: 8 ص–8 م'],
            'Arabic with Arabic digits' => ['الجمعة، السبت: ١٠ ص–٦ م', 'Fri, Sat: 10AM–6PM', 'الجمعة، السبت: 10 ص–6 م'],
            'Arabic without hamza' => ['الاحد–الاثنين: 9 ص–1 م', 'Sun–Mon: 9AM–1PM', 'الأحد–الإثنين: 9 ص–1 م'],
            '24-hour clock' => ['Mon: 08:30–20:00', 'Mon: 8:30AM–8PM', 'الإثنين: 8:30 ص–8 م'],
            'two periods' => ['Sat: 9AM–12PM, 4PM–9PM', 'Sat: 9AM–12PM, 4PM–9PM', 'السبت: 9 ص–12 م، 4 م–9 م'],
            'closed' => ['Fri: closed', 'Fri: Closed', 'الجمعة: مغلق'],
        ];
    }

    #[Test]
    #[DataProvider('lines')]
    public function a_line_is_shown_in_both_languages(string $typed, string $english, string $arabic): void
    {
        $this->assertSame($english, OpeningHours::display($typed, 'en'));
        $this->assertSame($arabic, OpeningHours::display($typed, 'ar'));
        // Either text can be typed again without changing the meaning.
        $this->assertSame($english, OpeningHours::display($arabic, 'en'));
    }

    /** @return array<string, array{string}> */
    public static function otherTexts(): array
    {
        return array_map(fn (string $text): array => [$text], [
            'no days' => '8AM–8PM',
            'no times' => 'Sun–Thu',
            'times without AM or PM' => 'Sun–Thu: 8–8',
            'impossible hour' => 'Sun: 13PM–14PM',
            'impossible minute' => 'Sun: 8:75AM–9AM',
            'one time' => 'Sun: 8AM',
            'unknown day' => 'Someday: 8AM–8PM',
            'empty' => '',
        ]);
    }

    #[Test]
    #[DataProvider('otherTexts')]
    public function any_other_text_is_shown_unchanged(string $text): void
    {
        $this->assertNull(OpeningHours::parse($text));
        $this->assertSame($text, OpeningHours::display($text, 'ar'));
    }

    #[Test]
    public function search_engines_get_the_days_that_were_written(): void
    {
        $this->assertSame([[
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Friday', 'Saturday', 'Sunday'],
            'opens' => '10:00',
            'closes' => '00:00',
        ]], OpeningHours::parse('Fri–Sun: 10AM–12AM')->toSchema());
        $this->assertSame([], OpeningHours::parse('Fri: Closed')->toSchema());
        $this->assertCount(2, OpeningHours::parse('Sat: 9AM–12PM, 4PM–9PM')->toSchema());
    }
}
