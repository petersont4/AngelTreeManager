<?php

namespace App\Filament;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sorts a table column with words, for sortable(query: SortText::by('name')).
 *
 * The database puts every capital before every small letter, so "de Vries" would come after "Zimmer".
 */
class SortText
{
    /** @return Closure(Builder, string): Builder */
    public static function by(string ...$columns): Closure
    {
        return function (Builder $query, string $direction) use ($columns): Builder {
            foreach ($columns as $column) {
                $query->orderBy(DB::raw("lower({$column})"), $direction);
            }

            return $query;
        };
    }
}
