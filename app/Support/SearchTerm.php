<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * Ligtas na "contains" search para sa tinype na text. Ine-escape ang % at _ gamit ang "!" dahil pareho ang kilos nito
 * sa MySQL, MariaDB at SQLite.
 */
final class SearchTerm
{
    public const MAX_LENGTH = 100;

    /** Nililinis ang tinype na search text (spaces at haba). */
    public static function clean(mixed $value): string
    {
        $value = is_string($value) ? trim(preg_replace('/\s+/u', ' ', $value) ?? '') : '';

        return mb_substr($value, 0, self::MAX_LENGTH);
    }

    /** LIKE pattern na naka-escape na. */
    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }

    /**
     * Dinadagdag ang "(column1 contains term OR column2 contains term ...)" bilang isang group na naka-AND (o naka-OR
     * kapag $boolean 'or'), kaya hindi nito niluluwagan ang ibang conditions. Code ang nagtatakda ng columns.
     */
    public static function whereContains(Builder $query, array $columns, string $term, string $boolean = 'and'): void
    {
        $query->where(function (Builder $group) use ($columns, $term) {
            foreach ($columns as $column) {
                $group->orWhereRaw($column." LIKE ? ESCAPE '!'", [self::pattern($term)]);
            }
        }, boolean: $boolean);
    }

    /** "#12", "Request 12", "request #12" o "12" bilang request number; null kapag iba. */
    public static function requestNumber(string $term): ?int
    {
        $number = preg_replace('/\A(?:request\s*)?#?\s*/i', '', $term);

        return $number !== '' && ctype_digit($number) && strlen($number) <= 18 ? (int) $number : null;
    }
}
