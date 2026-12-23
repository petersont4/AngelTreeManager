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
        Schema::table('families', function (Blueprint $table) {
            $table->string('guardian_first_name')->default('');
            $table->string('guardian_last_name')->default('')->index();
            // The guardian's relationship to the children. Empty until the interview is finished.
            $table->string('guardian_relationship')->nullable();
            // True once staff have said whether an earlier record is the same family.
            $table->boolean('earlier_family_checked')->default(false);
        });

        Schema::table('children', function (Blueprint $table) {
            $table->string('first_name')->default('');
            // Empty until the interview is finished.
            $table->string('last_name')->nullable()->index();
        });

        // Everyone in a household has the family's address.
        Schema::table('household_members', fn (Blueprint $table) => $table->dropColumn('address'));

        // Names already entered: the last word becomes the last name.
        DB::table('families')->select('id', 'guardian_name')->chunkById(200, fn (Collection $families) => $families
            ->each(fn (object $family) => DB::table('families')->where('id', $family->id)->update([
                'guardian_first_name' => $this->firstName($family->guardian_name),
                'guardian_last_name' => $this->lastName($family->guardian_name),
            ])));

        DB::table('children')->select('id', 'name')->chunkById(200, fn (Collection $children) => $children
            ->each(fn (object $child) => DB::table('children')->where('id', $child->id)->update([
                'first_name' => $this->firstName($child->name),
                'last_name' => $this->lastName($child->name) ?: null,
            ])));

        Schema::table('families', fn (Blueprint $table) => $table->dropColumn('guardian_name'));
        Schema::table('children', fn (Blueprint $table) => $table->dropColumn('name'));
    }

    public function down(): void
    {
        Schema::table('household_members', fn (Blueprint $table) => $table->string('address')->nullable());
        Schema::table('families', fn (Blueprint $table) => $table->string('guardian_name')->default(''));
        Schema::table('children', fn (Blueprint $table) => $table->string('name')->default(''));

        DB::table('families')->update(['guardian_name' => DB::raw("trim(guardian_first_name || ' ' || guardian_last_name)")]);
        DB::table('children')->update(['name' => DB::raw("trim(first_name || ' ' || coalesce(last_name, ''))")]);

        Schema::table('families', function (Blueprint $table) {
            $table->dropIndex(['guardian_last_name']);
            $table->dropColumn(['guardian_first_name', 'guardian_last_name', 'guardian_relationship', 'earlier_family_checked']);
        });
        Schema::table('children', function (Blueprint $table) {
            $table->dropIndex(['last_name']);
            $table->dropColumn(['first_name', 'last_name']);
        });
    }

    private function firstName(string $name): string
    {
        return Str::contains(trim($name), ' ') ? trim(Str::beforeLast(trim($name), ' ')) : trim($name);
    }

    private function lastName(string $name): string
    {
        return Str::contains(trim($name), ' ') ? Str::afterLast(trim($name), ' ') : '';
    }
};
