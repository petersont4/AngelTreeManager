<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Finds addresses in OpenStreetMap that match what somebody is typing.
 *
 * It asks a Photon server (https://github.com/komoot/photon), which needs no key. Only the
 * typed text and a rough area are sent. Whatever goes wrong there, the answer is an empty
 * list, because people can always type the address themselves.
 */
class AddressSearch
{
    private const MOST_SUGGESTIONS = 5;

    /** OpenStreetMap has the names of the states, but the family form wants two letters. */
    private const STATES = [
        'Alabama' => 'AL', 'Alaska' => 'AK', 'Arizona' => 'AZ', 'Arkansas' => 'AR', 'California' => 'CA',
        'Colorado' => 'CO', 'Connecticut' => 'CT', 'Delaware' => 'DE', 'District of Columbia' => 'DC', 'Florida' => 'FL',
        'Georgia' => 'GA', 'Hawaii' => 'HI', 'Idaho' => 'ID', 'Illinois' => 'IL', 'Indiana' => 'IN',
        'Iowa' => 'IA', 'Kansas' => 'KS', 'Kentucky' => 'KY', 'Louisiana' => 'LA', 'Maine' => 'ME',
        'Maryland' => 'MD', 'Massachusetts' => 'MA', 'Michigan' => 'MI', 'Minnesota' => 'MN', 'Mississippi' => 'MS',
        'Missouri' => 'MO', 'Montana' => 'MT', 'Nebraska' => 'NE', 'Nevada' => 'NV', 'New Hampshire' => 'NH',
        'New Jersey' => 'NJ', 'New Mexico' => 'NM', 'New York' => 'NY', 'North Carolina' => 'NC', 'North Dakota' => 'ND',
        'Ohio' => 'OH', 'Oklahoma' => 'OK', 'Oregon' => 'OR', 'Pennsylvania' => 'PA', 'Puerto Rico' => 'PR',
        'Rhode Island' => 'RI', 'South Carolina' => 'SC', 'South Dakota' => 'SD', 'Tennessee' => 'TN', 'Texas' => 'TX',
        'Utah' => 'UT', 'Vermont' => 'VT', 'Virginia' => 'VA', 'Washington' => 'WA', 'West Virginia' => 'WV',
        'Wisconsin' => 'WI', 'Wyoming' => 'WY',
    ];

    /**
     * "number_is_known" is false when only the street is in OpenStreetMap. The address then has
     * the house number that was typed, and the zip code may belong to another part of the street.
     *
     * @return list<array{address: string, city: string, state: string, zip: string, number_is_known: bool, latitude: float, longitude: float}>
     */
    public static function find(string $typed): array
    {
        $typed = Str::squish($typed);

        if (blank(config('services.address_search.url')) || Cache::has('address-search-is-down')) {
            return [];
        }

        try {
            $places = Http::connectTimeout(2)
                ->timeout(4)
                ->get(config('services.address_search.url').'?'.self::question($typed))
                ->throw()
                ->json('features');
        } catch (ConnectionException|RequestException) {
            // Leave it alone for a minute, instead of making everyone wait for it again and again.
            Cache::put('address-search-is-down', true, now()->addMinute());

            return [];
        }

        return self::suggestions(collect(is_array($places) ? $places : []), self::houseNumber($typed));
    }

    /** Suggest addresses around here first from now on. Rounded to about 10 km, so it does not point at a home. */
    public static function preferAreaOf(float $latitude, float $longitude): void
    {
        Cache::forever('address-search-area', ['lat' => round($latitude, 1), 'lon' => round($longitude, 1)]);
    }

    private static function question(string $typed): string
    {
        return http_build_query([
            'q' => $typed,
            'limit' => 10,
            'lang' => 'en',
            'countrycode' => config('services.address_search.country'),
            ...Cache::get('address-search-area', []),
        ]).'&layer=house&layer=street'; // PHP would write a repeated name as layer[0].
    }

    /** The number that a typed address starts with: 12, 12B, 12-14 or 12 1/2, but not the 5 of "5th Avenue". */
    private static function houseNumber(string $typed): ?string
    {
        return preg_match('/^\d+[a-z]?(-\d+[a-z]?)?( \d\/\d)?(?= )/i', $typed, $match) ? $match[0] : null;
    }

    /**
     * @param  Collection<int, mixed>  $places
     * @return list<array<string, mixed>>
     */
    private static function suggestions(Collection $places, ?string $typedNumber): array
    {
        [$known, $streetsOnly] = $places
            ->map(fn (mixed $place) => self::suggestion($place, $typedNumber))
            ->filter()
            ->partition('number_is_known');

        $place = fn (array $suggestion) => Str::lower("{$suggestion['address']}|{$suggestion['city']}|{$suggestion['state']}");
        $placesKnown = $known->map($place);

        return $known
            ->concat($streetsOnly->reject(fn (array $suggestion) => $placesKnown->contains($place($suggestion))))
            ->unique(fn (array $suggestion) => $place($suggestion).'|'.$suggestion['zip'])
            ->take(self::MOST_SUGGESTIONS)
            ->values()
            ->all();
    }

    /** @return array<string, mixed>|null */
    private static function suggestion(mixed $place, ?string $typedNumber): ?array
    {
        $details = data_get($place, 'properties', []);
        $number = $details['housenumber'] ?? null;
        // A street has its own name as "name". A house has the name of its street as "street".
        $street = $details['street'] ?? (($details['osm_key'] ?? null) === 'highway' ? $details['name'] ?? null : null);

        if (blank($street) || blank($number ?? $typedNumber)) {
            return null;
        }

        // Another house on the same street still tells which street was meant.
        $numberIsKnown = filled($number) && ($typedNumber === null || Str::lower($number) === Str::lower($typedNumber));
        $state = $details['state'] ?? '';

        return [
            'address' => ($numberIsKnown ? $number : $typedNumber)." {$street}",
            'city' => $details['city'] ?? $details['locality'] ?? $details['district'] ?? '',
            'state' => self::STATES[$state] ?? (strlen($state) === 2 ? $state : ''),
            'zip' => $details['postcode'] ?? '',
            'number_is_known' => $numberIsKnown,
            'latitude' => (float) data_get($place, 'geometry.coordinates.1'),
            'longitude' => (float) data_get($place, 'geometry.coordinates.0'),
        ];
    }
}
