<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->string('address_2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('zip')->nullable();
        });

        // Split addresses written like "12 Oak St, Springfield, IL 62701". Any other stays as it is, for staff to correct.
        DB::table('families')->select('id', 'address')->whereNotNull('address')->chunkById(200, fn (Collection $families) => $families
            ->each(function (object $family) {
                if (preg_match('/^(.+),\s*([^,]+),\s*([a-z]{2})\s+(\d{5}(?:-\d{4})?)$/is', trim($family->address), $parts)) {
                    DB::table('families')->where('id', $family->id)->update([
                        'address' => $parts[1],
                        'city' => $parts[2],
                        'state' => strtoupper($parts[3]),
                        'zip' => $parts[4],
                    ]);
                }
            }));
    }

    public function down(): void
    {
        DB::table('families')->select('id', 'address', 'address_2', 'city', 'state', 'zip')->chunkById(200, fn (Collection $families) => $families
            ->each(fn (object $family) => DB::table('families')->where('id', $family->id)->update([
                'address' => implode(', ', array_filter([
                    $family->address, $family->address_2, $family->city, trim("{$family->state} {$family->zip}"),
                ])) ?: null,
            ])));

        Schema::table('families', function (Blueprint $table) {
            $table->dropColumn(['address_2', 'city', 'state', 'zip']);
        });
    }
};
