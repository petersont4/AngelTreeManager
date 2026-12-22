<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_year_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('number');
            // The same family's record from an earlier year.
            $table->foreignId('previous_family_id')->nullable()->index()->constrained('families')->nullOnDelete();
            $table->string('guardian_name');
            // Empty until the interview is finished.
            $table->string('address')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->boolean('id_checked')->default(false);
            $table->text('notes')->nullable();
            $table->dateTime('pickup_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['program_year_id', 'number']);
            $table->index(['program_year_id', 'pickup_at']);
        });

        Schema::create('household_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('relationship')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            // Empty when it is the same as the family's.
            $table->string('address')->nullable();
            $table->timestamps();
        });

        Schema::create('children', function (Blueprint $table) {
            $table->id();
            // Repeats the family's year so the database can keep child numbers unique within it.
            $table->foreignId('program_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('family_id')->index()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            // The same child's record from an earlier year.
            $table->foreignId('previous_child_id')->nullable()->index()->constrained('children')->nullOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('age')->nullable();
            $table->string('gender')->nullable();
            $table->string('shirt_size')->nullable();
            $table->string('pants_size')->nullable();
            $table->string('shoe_size')->nullable();
            $table->timestamps();

            $table->unique(['program_year_id', 'number']);
        });

        // One row per wish, because each wish gets its own tag.
        Schema::create('wishes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('description')->nullable();
            $table->timestamps();

            $table->unique(['child_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishes');
        Schema::dropIfExists('children');
        Schema::dropIfExists('household_members');
        Schema::dropIfExists('families');
    }
};
