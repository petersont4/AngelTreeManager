<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Tells whether two typed addresses are the same place, such as "12 Oak Street" and "12 oak st., Springfield". */
class Address
{
    private const ABBREVIATIONS = [
        'street' => 'st', 'avenue' => 'ave', 'av' => 'ave', 'road' => 'rd', 'drive' => 'dr', 'lane' => 'ln',
        'court' => 'ct', 'boulevard' => 'blvd', 'place' => 'pl', 'circle' => 'cir', 'highway' => 'hwy',
        'parkway' => 'pkwy', 'terrace' => 'ter', 'trail' => 'trl', 'square' => 'sq',
        'north' => 'n', 'south' => 's', 'east' => 'e', 'west' => 'w',
        'northeast' => 'ne', 'northwest' => 'nw', 'southeast' => 'se', 'southwest' => 'sw',
        'saint' => 'st', 'fort' => 'ft', 'mount' => 'mt',
        'apartment' => 'apt', 'unit' => 'apt', '#' => 'apt',
    ];

    /**
     * True when the addresses are the same, or when one only leaves off the end
     * of the other. People often skip the city, or forget the apartment.
     */
    public static function isSame(?string $one, ?string $other): bool
    {
        $one = self::words($one);
        $other = self::words($other);
        $length = min(count($one), count($other));

        // A single word, such as a house number, is not enough to go on.
        return $length >= 2 && array_slice($one, 0, $length) === array_slice($other, 0, $length);
    }

    /**
     * The words of an address in lower case, without punctuation, and shortened the usual way.
     *
     * @return list<string>
     */
    public static function words(?string $address): array
    {
        preg_match_all('/#|[\p{L}\p{N}]+/u', str_replace(["'", '’', '.'], '', Str::lower($address ?? '')), $matches);

        $words = array_map(fn (string $word) => self::ABBREVIATIONS[$word] ?? $word, $matches[0]);

        // "Apt #4" has become "apt apt 4".
        return array_values(array_filter(
            $words,
            fn (string $word, int $index) => $word !== 'apt' || ($words[$index - 1] ?? null) !== 'apt',
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
