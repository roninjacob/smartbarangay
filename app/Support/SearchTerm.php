<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Safe "contains" matching for typed search text. % and _ are escaped so they match themselves, using "!" as
 * the escape character because it behaves the same on MySQL, MariaDB and SQLite.
 */
final class SearchTerm
{
    public const MAX_LENGTH = 100;

    public static function clean(mixed $value): string
    {
        $value = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';

        return mb_substr($value, 0, self::MAX_LENGTH);
    }

    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    /**
     * Adds "(column1 contains term OR column2 contains term ...)" as one AND-ed group (or one OR-ed group with
     * $boolean 'or'), so it never loosens a relation or other constraint around it. Columns are fixed by the code.
     */
    public static function whereContains(Builder $query, array $columns, string $term, string $boolean = 'and'): void
    {
        $query->where(function (Builder $group) use ($columns, $term) {
            foreach ($columns as $column) {
                $group->orWhereRaw($column." LIKE ? ESCAPE '!'", [self::pattern($term)]);
            }
        }, boolean: $boolean);
    }

    /** "#12", "Request 12", "request #12" or "12" as a request number; null for anything else. */
    public static function requestNumber(string $term): ?int
    {
        $number = preg_replace('/\A(?:request\s*)?#?\s*/i', '', $term);

        return $number !== '' && ctype_digit($number) && strlen($number) <= 18 ? (int) $number : null;
    }
}
