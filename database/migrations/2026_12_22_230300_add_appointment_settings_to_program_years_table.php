<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_years', function (Blueprint $table) {
            $table->unsignedSmallInteger('appointment_minutes')->default(5);
            $table->unsignedSmallInteger('families_per_appointment')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('program_years', function (Blueprint $table) {
            $table->dropColumn(['appointment_minutes', 'families_per_appointment']);
        });
    }
};
