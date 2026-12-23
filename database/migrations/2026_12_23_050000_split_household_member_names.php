<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('household_members', function (Blueprint $table) {
            $table->string('first_name')->default('');
            $table->string('last_name')->nullable();
        });

        // Names already entered: the last word becomes the last name.
        DB::table('household_members')->select('id', 'name')->chunkById(200, fn (Collection $members) => $members
            ->each(function (object $member) {
                $name = trim($member->name);
                $hasLastName = Str::contains($name, ' ');

                DB::table('household_members')->where('id', $member->id)->update([
                    'first_name' => $hasLastName ? trim(Str::beforeLast($name, ' ')) : $name,
                    'last_name' => $hasLastName ? Str::afterLast($name, ' ') : null,
                ]);
            }));

        Schema::table('household_members', fn (Blueprint $table) => $table->dropColumn('name'));
    }

    public function down(): void
    {
        Schema::table('household_members', fn (Blueprint $table) => $table->string('name')->default(''));

        DB::table('household_members')->update(['name' => DB::raw("trim(first_name || ' ' || coalesce(last_name, ''))")]);

        Schema::table('household_members', fn (Blueprint $table) => $table->dropColumn(['first_name', 'last_name']));
    }
};
