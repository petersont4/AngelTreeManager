<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->date('registration_opens_on');
            $table->date('registration_closes_on');
            $table->date('return_deadline');
            $table->boolean('is_current')->default(false);
            $table->timestamps();
        });

        // A partial unique index: the database itself refuses a second current year.
        // Laravel's schema builder has no method for this, so it is written as SQL.
        DB::statement('CREATE UNIQUE INDEX program_years_one_current ON program_years (is_current) WHERE is_current');

        Schema::create('pickup_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_year_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();
        });

        // Which locations take part in which year.
        Schema::create('location_program_year', function (Blueprint $table) {
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('program_year_id')->constrained()->cascadeOnDelete();
            $table->primary(['location_id', 'program_year_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_program_year');
        Schema::dropIfExists('pickup_days');
        Schema::dropIfExists('program_years');
    }
};
