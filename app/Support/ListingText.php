<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

final class ListingText
{
    private const HUNGARIAN = ['Á' => 'a', 'á' => 'a', 'É' => 'e', 'é' => 'e', 'Í' => 'i', 'í' => 'i',
        'Ó' => 'o', 'ó' => 'o', 'Ö' => 'o', 'ö' => 'o', 'Ő' => 'o', 'ő' => 'o', 'Ú' => 'u', 'ú' => 'u',
        'Ü' => 'u', 'ü' => 'u', 'Ű' => 'u', 'ű' => 'u'];

    public static function normalized(string $text): string
    {
        return mb_strtolower(strtr($text, self::HUNGARIAN));
    }

    public static function contains(Builder|\Illuminate\Database\Query\Builder $query, string $column, string $word, string $boolean = 'and'): Builder|\Illuminate\Database\Query\Builder
    {
        $base = $query instanceof Builder ? $query->getQuery() : $query;
        $field = $base->getGrammar()->wrap($column);
        // MySQL uses the database collation. Normalize the same Hungarian characters on SQLite.
        if ($query->getConnection()->getDriverName() === 'sqlite') {
            foreach (self::HUNGARIAN as $from => $to) {
                $field = "REPLACE($field, '$from', '$to')";
            }
            $word = strtr($word, self::HUNGARIAN);
        }

        return $query->whereRaw("$field LIKE ? ESCAPE '!'", ['%'.strtr($word, ['!' => '!!', '%' => '!%', '_' => '!_']).'%'], $boolean);
    }
}
