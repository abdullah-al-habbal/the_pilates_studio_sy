<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/** The Operation Panel has one of everything: docs/operations-panel/13-design-system.md. */
class OperationsDesignSystemTest extends TestCase
{
    private const array BLADE = ['resources/views/admin/operations', 'resources/views/components/operations'];

    private const array JS = ['public/js/operations'];

    private const array CSS = ['resources/css/operations'];

    /** @return array<string, array{0: list<string>, 1: string, 2: list<string>}> places, what is not allowed there, the files it belongs in */
    public static function rules(): array
    {
        $markup = [...self::BLADE, ...self::JS];

        return [
            'colours are named after what they are for' => [$markup, '/(?:bg|text|border|ring|divide|from|to|fill|stroke)-(?:slate|gray|zinc|red|rose|amber|yellow|green|emerald|blue|sky|indigo|violet|primary)-\d+/', []],
            'colour values are tokens' => [self::CSS, '/#[0-9a-f]{3,8}\b(?=[;\s,)])/i', ['tokens.css']],
            'dark mode is in the tokens' => [$markup, '/(?<![\w-])dark:/', []],
            'corners and shadows are in the shared parts' => [$markup, '/(?<![\w-])(?:rounded-(?:sm|md|lg|2xl|3xl)|shadow-\w+)/', []],
            'no handlers in the markup' => [$markup, '/\son(?:click|change|submit|input|key\w+)="/', []],
            'only a measured length is an inline style' => [$markup, '/style="(?!(?:inline|block)-size: |background: \$\{esc\()/', []],
            'one dialog' => [self::JS, '/showModal\(|<dialog/', ['dialog.js']],
            'no dialogs of the browser' => [self::JS, '/window\.(?:alert|confirm|prompt)\(|(?<![\w.])(?:alert|prompt)\(/', []],
            'one way to write dates and numbers' => [self::JS, '/\bIntl\.|\.toLocale\w*String\(/', ['format.js']],
            'one table' => [self::JS, '/<table/', ['parts.js']],
            'one fold' => [$markup, '/class="disclosure[^>]*><span class="chevron"/', ['fold.js', 'fold.blade.php', 'quick-stats-widget.blade.php', 'overview.blade.php']],
            'one way to escape' => [self::JS, '/replace(?:All)?\([^)]*&(?:lt|amp);/', ['text.js']],
            'money and dates of the records screens' => [['app/Records'], '/isoFormat|translatedFormat|number_format\([^\n]*(?:amount|price|currency)/', []],
        ];
    }

    /** @param list<string> $places @param list<string> $home */
    #[DataProvider('rules')]
    public function test_it_is_made_of_the_shared_parts_only(array $places, string $forbidden, array $home): void
    {
        $root = dirname(__DIR__, 2) . '/';
        $found = [];
        foreach (Finder::create()->files()->in(array_map(fn (string $place): string => $root . $place, $places)) as $file) {
            if (in_array($file->getFilename(), $home, true)) {
                continue;
            }
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                if (preg_match($forbidden, $line, $match) === 1) {
                    $found[] = str_replace($root, '', $file->getPathname()) . ':' . ($number + 1) . "  {$match[0]}";
                }
            }
        }

        $this->assertSame([], $found);
    }
}
