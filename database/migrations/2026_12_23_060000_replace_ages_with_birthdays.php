<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An age does not say which day someone was born, so nothing can be carried
 * over: birthdays have to be typed in for people who were already entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['children', 'household_members'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->date('birthday')->nullable();
                $table->dropColumn('age');
            });
        }
    }

    public function down(): void
    {
        foreach (['children', 'household_members'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->unsignedTinyInteger('age')->nullable();
                $table->dropColumn('birthday');
            });
        }
    }
};
