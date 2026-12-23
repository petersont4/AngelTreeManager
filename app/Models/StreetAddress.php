<?php

namespace App\Models;

use App\Support\Address;
use Database\Factories\StreetAddressFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * An address that can be suggested while somebody types. These are a copy of public
 * data, loaded by App\Console\Commands\LoadAddresses, and have nothing to do with households.
 */
class StreetAddress extends Model
{
    /** @use HasFactory<StreetAddressFactory> */
    use HasFactory;

    private const MOST_SUGGESTIONS = 5;

    public $timestamps = false;

    /**
     * "number_is_known" is false when only the street is in the list, such as for a new home.
     * The address then has the house number that was typed, and the zip code may belong to
     * another part of the street.
     *
     * @return list<array{address: string, city: string, state: string, zip: string, number_is_known: bool}>
     */
    public static function suggestionsFor(string $typed): array
    {
        // A number, such as 12, 12B, 12-14 or 12 1/2, and then at least the start of a street.
        if (! preg_match('/^(\d+(?:-?[a-z]|-\d+)?(?: \d\/\d)?) (.+)$/iu', Str::squish($typed), $parts)) {
            return [];
        }

        [, $number, $rest] = $parts;
        $words = Address::words($rest);

        if ($words === []) {
            return [];
        }

        $found = self::query()->where('number', Str::lower($number))->matching($words)->limit(50)->get();
        $isKnown = $found->isNotEmpty();

        if (! $isKnown) {
            $found = self::query()->matching($words)
                ->select(['street', 'city', 'state', 'zip', 'words'])->distinct()
                ->orderBy('street')->orderBy('city')->orderBy('zip')
                ->limit(50)->get();
        }

        return self::bestFirst($found, $words)
            ->take(self::MOST_SUGGESTIONS)
            ->map(fn (self $address) => [
                'address' => Str::upper($number)." {$address->street}",
                'city' => $address->city,
                'state' => $address->state,
                'zip' => $address->zip,
                'number_is_known' => $isKnown,
            ])
            ->values()
            ->all();
    }

    /**
     * What is saved in "words": the street both as written and shortened, so that "oak str",
     * "oak street" and "oak st" all find it, and then the place.
     */
    public static function wordsFor(string $street, string $city, string $state, string $zip): string
    {
        $written = preg_split('/[^\pL\pN]+/u', Str::lower(str_replace(["'", '.'], '', "{$street} {$city}")), flags: PREG_SPLIT_NO_EMPTY);

        return ' '.implode(' ', array_unique([...Address::words($street), ...$written, ...Address::words("{$city} {$state} {$zip}")]));
    }

    /**
     * Has every typed word, or a word that starts with it.
     *
     * @param  Builder<self>  $query
     * @param  list<string>  $words
     */
    public function scopeMatching(Builder $query, array $words): void
    {
        // Address::words() leaves only letters and digits, so there is no % or _ to escape.
        foreach ($words as $word) {
            $query->where('words', 'like', "% {$word}%");
        }
    }

    /**
     * Streets that start with what was typed come before those that have it further on.
     *
     * @param  Collection<int, self>  $addresses
     * @param  list<string>  $words
     * @return Collection<int, self>
     */
    private static function bestFirst(Collection $addresses, array $words): Collection
    {
        return $addresses->sortBy([
            fn (self $a, self $b) => str_starts_with($b->words, " {$words[0]}") <=> str_starts_with($a->words, " {$words[0]}"),
            ['street', 'asc'],
            ['city', 'asc'],
        ]);
    }
}
