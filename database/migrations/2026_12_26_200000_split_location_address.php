<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATES = 'AL|AK|AZ|AR|CA|CO|CT|DE|DC|FL|GA|HI|ID|IL|IN|IA|KS|KY|LA|ME|MD|MA|MI|MN|MS|MO|MT|NE|NV|NH|NJ|NM|NY|NC|ND|OH|OK|OR|PA|PR|RI|SC|SD|TN|TX|UT|VT|VA|WA|WV|WI|WY';

    // A place name, not something like "Suite B".
    private const CITY = '(?!(?:suite|ste|unit|apt|apartment|floor|fl|bldg|building|room|rm|box)\b)[^,\s\d][^,\n\d]*?';

    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->string('address_2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
        });

        DB::table('locations')->select('id', 'address')->whereNotNull('address')->chunkById(200, fn (Collection $locations) => $locations
            ->each(function (object $location) {
                if ($parts = $this->split($location->address)) {
                    DB::table('locations')->where('id', $location->id)->update($parts);
                }
            }));
    }

    public function down(): void
    {
        DB::table('locations')->select('id', 'address', 'address_2', 'city', 'state', 'zip')->chunkById(200, fn (Collection $locations) => $locations
            ->each(fn (object $location) => DB::table('locations')->where('id', $location->id)->update([
                'address' => implode(', ', array_filter([
                    $location->address, $location->address_2, $location->city, trim("{$location->state} {$location->zip}"),
                ])) ?: null,
            ])));

        Schema::table('locations', function (Blueprint $table) {
            $table->dropColumn(['address_2', 'city', 'state', 'zip']);
        });
    }

    /**
     * Only when it is clear where each part ends. Any other address stays in the first box as
     * it was typed, for staff to divide.
     *
     * @return array{address: string, city: string, state: string, zip: string}|null
     */
    private function split(string $address): ?array
    {
        $end = '(?<state>'.self::STATES.')\s+(?<zip>\d{5}(?:-\d{4})?)';
        $city = '(?<city>'.self::CITY.')';

        // "12 Oak St, Springfield, IL 62701", perhaps with a new line instead of the first comma,
        // or "12 Oak St, Springfield IL 62701", which has to start with a house number and have one comma.
        $isClear = preg_match("/^(?<address>.*\S)\s*[,\\n]\s*{$city}\s*,\s*{$end}$/isuD", trim($address), $parts)
            || preg_match("/^(?<address>\d[^,\\n]*?)\s*[,\\n]\s*{$city}\s+{$end}$/iuD", trim($address), $parts);

        return $isClear ? [
            'address' => $parts['address'],
            'city' => $parts['city'],
            'state' => strtoupper($parts['state']),
            'zip' => $parts['zip'],
        ] : null;
    }
};
