<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * The search boxes on the admin pages: "contains these words", not case sensitive, the same on
 * SQLite (your computer) and Postgres (Supabase), where a plain LIKE is case sensitive.
 * % and _ typed by the admin are searched for as they are (not as wildcards).
 * The LIKE escape character is "!", not a backslash: PDO's Postgres driver reads ESCAPE '\' as an escaped quote,
 * which swallowed the next "?" and made every search fail on Supabase (SQLSTATE HY093).
 */
class AdminSearch
{
    /** At most this many characters are searched for. */
    public const MAX = 100;

    /** The cleaned search text from the address bar ('' = no search). */
    public static function text(mixed $value): string
    {
        return is_string($value) ? trim(mb_substr($value, 0, self::MAX)) : '';
    }

    /** The LIKE pattern for $text: lower case, wildcards escaped with "!". */
    public static function pattern(string $text): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($text)) . '%';
    }

    /**
     * Adds "OR LOWER(column) LIKE pattern" for one column. Only inside a where(fn) group: never directly in a
     * whereHas() callback (the OR would undo the relation's own condition); use whereAnyContains() there.
     */
    public static function orWhereContains(Builder $q, string $column, string $text): Builder
    {
        return $q->orWhereRaw('LOWER(' . $q->getQuery()->getGrammar()->wrap($column) . ") LIKE ? ESCAPE '!'", [self::pattern($text)]);
    }

    /** Adds one group: any of $columns contains $text. */
    public static function whereAnyContains(Builder $q, array $columns, string $text): Builder
    {
        return $q->where(function (Builder $w) use ($columns, $text) {
            foreach ($columns as $column) {
                self::orWhereContains($w, $column, $text);
            }
        });
    }
}
