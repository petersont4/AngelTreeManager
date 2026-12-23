<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** People log in with a username, and the email address becomes optional. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique();
            $table->string('email')->nullable()->change();
        });

        // Existing accounts get the part of their email address before the @, or before a +.
        // When two people would get the same one, the later account gets a number after it.
        foreach (DB::table('users')->orderBy('id')->get(['id', 'email']) as $user) {
            $base = Str::of($user->email)->before('@')->before('+')->lower()->replaceMatches('/[^a-z0-9._-]/', '')->toString() ?: 'user';
            $username = $base;

            for ($number = 2; DB::table('users')->where('username', $username)->exists(); $number++) {
                $username = $base.$number;
            }

            DB::table('users')->where('id', $user->id)->update(['username' => $username]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable(false)->change();
        });
    }

    /** The email address stays optional, because some accounts may not have one by now. */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
