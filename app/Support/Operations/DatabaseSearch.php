<?php

declare(strict_types=1);

namespace App\Support\Operations;

use Illuminate\Database\Eloquent\Builder;

/**
 * The panel's search, done by the database: every word typed must appear in one of the columns. Case, accents and the
 * Arabic letter forms people mix (أ/ا, ة/ه, ى/ي) do not matter, like in SearchText.
 */
final class DatabaseSearch
{
    private const LOCALES = ['en', 'ar'];

    private const SAME_LETTER = ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ؤ' => 'و', 'ئ' => 'ي', 'ة' => 'ه', 'ى' => 'ي'];

    /** Tatweel and the vowel marks. */
    private const IGNORED = ["\u{0640}", "\u{064B}", "\u{064C}", "\u{064D}", "\u{064E}", "\u{064F}", "\u{0650}", "\u{0651}", "\u{0652}"];

    /**
     * @param  list<string>  $columns  column, relation.column or json->key; a translated attribute means both languages
     */
    public static function apply(Builder $query, array $columns, string $term): void
    {
        foreach (array_filter(explode(' ', SearchText::normalize($term)), fn (string $word): bool => $word !== '') as $word) {
            $like = '%' . addcslashes($word, '\\%_') . '%';

            $query->where(function (Builder $any) use ($columns, $like): void {
                foreach ($columns as $column) {
                    if (str_contains($column, '.')) {
                        $dot = (int) strrpos($column, '.');
                        $any->orWhereHas(substr($column, 0, $dot), fn (Builder $related) => $related->where(
                            fn (Builder $inner) => self::orLike($inner, substr($column, $dot + 1), $like),
                        ));
                    } else {
                        self::orLike($any, $column, $like);
                    }
                }
            });
        }
    }

    /** Only the texts of a translated column are searched, never the language keys stored beside them. */
    private static function orLike(Builder $query, string $column, string $like): void
    {
        $model = $query->getModel();
        $translated = method_exists($model, 'isTranslatableAttribute') && $model->isTranslatableAttribute($column);

        foreach ($translated ? array_map(fn (string $locale): string => "{$column}->{$locale}", self::LOCALES) : [$column] as $name) {
            $sql = 'CONVERT(' . $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($name)) . ' USING utf8mb4)';

            foreach (self::SAME_LETTER as $from => $to) {
                $sql = "REPLACE({$sql}, '{$from}', '{$to}')";
            }

            foreach (self::IGNORED as $mark) {
                $sql = "REPLACE({$sql}, '{$mark}', '')";
            }

            $query->orWhereRaw("{$sql} COLLATE utf8mb4_unicode_ci LIKE ?", [$like]);
        }
    }
}
