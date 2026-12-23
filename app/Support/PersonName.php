<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PersonName
{
    /**
     * Every word must be in the first or last name, so "maria exa" finds Maria Example.
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function search(Builder $query, string $search, string $first = 'first_name', string $last = 'last_name'): void
    {
        foreach (preg_split('/\s+/u', trim($search)) as $word) {
            $query->where(fn (Builder $query) => $query->whereLike($first, "%{$word}%")->orWhereLike($last, "%{$word}%"));
        }
    }
}
