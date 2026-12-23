<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The age is one box where people can type anything, such as "6 to 8" or "Teen". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forgotten_angels', function (Blueprint $table) {
            $table->string('age')->nullable();
        });

        foreach (DB::table('forgotten_angels')->get() as $angel) {
            $isRange = $angel->age_to !== null && $angel->age_to !== $angel->age_from;

            DB::table('forgotten_angels')->where('id', $angel->id)->update(['age' => match (true) {
                $isRange => "{$angel->age_from} to {$angel->age_to}",
                (int) $angel->age_from === 0 => 'under 1',
                default => (string) $angel->age_from,
            }]);
        }

        Schema::table('forgotten_angels', function (Blueprint $table) {
            $table->string('age')->nullable(false)->change();
            $table->dropColumn(['age_from', 'age_to']);
        });
    }

    /** Keeps the numbers that were typed. Words such as "Teen" become 0. */
    public function down(): void
    {
        Schema::table('forgotten_angels', function (Blueprint $table) {
            $table->unsignedSmallInteger('age_from')->default(0);
            $table->unsignedSmallInteger('age_to')->nullable();
        });

        foreach (DB::table('forgotten_angels')->get() as $angel) {
            preg_match('/^(\d{1,2})(?:\D+(\d{1,2}))?/', $angel->age, $ages);

            DB::table('forgotten_angels')->where('id', $angel->id)->update(['age_from' => $ages[1] ?? 0, 'age_to' => $ages[2] ?? null]);
        }

        Schema::table('forgotten_angels', function (Blueprint $table) {
            $table->unsignedSmallInteger('age_from')->default(null)->change();
            $table->dropColumn('age');
        });
    }
};
