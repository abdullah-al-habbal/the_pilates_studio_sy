<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every `window.__('scheduler_ui...')` key used by the scheduler JS must exist in English and Arabic.
 */
final class SchedulerJsTranslationKeysTest extends TestCase
{
    #[Test]
    public function every_scheduler_js_key_is_translated_in_both_languages(): void
    {
        $missing = [];

        foreach (glob(public_path('js/scheduler/*.js')) ?: [] as $file) {
            preg_match_all('/__\(\s*[\'"](scheduler_ui\.[A-Za-z0-9_.]+)[\'"]/', (string) file_get_contents($file), $m);

            foreach (array_unique($m[1]) as $key) {
                foreach (['en', 'ar'] as $locale) {
                    if (! is_string(trans("dashboard.{$key}", [], $locale)) || trans("dashboard.{$key}", [], $locale) === "dashboard.{$key}") {
                        $missing[] = "{$locale}: {$key} (" . basename($file) . ')';
                    }
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
