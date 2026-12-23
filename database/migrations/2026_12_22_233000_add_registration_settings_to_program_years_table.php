<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_years', function (Blueprint $table) {
            // Staff are warned about older children. Empty means no limit.
            $table->unsignedSmallInteger('child_age_limit')->nullable()->default(12);
            // The last numbers given out, so a number is never used twice, even after a deletion.
            $table->unsignedInteger('last_family_number')->default(0);
            $table->unsignedInteger('last_child_number')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('program_years', function (Blueprint $table) {
            $table->dropColumn(['child_age_limit', 'last_family_number', 'last_child_number']);
        });
    }
};
