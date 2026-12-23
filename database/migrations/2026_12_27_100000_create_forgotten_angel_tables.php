<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tags for spare gifts. They belong to no child, so they are kept apart from the wishes. */
return new class extends Migration
{
    public function up(): void
    {
        // What the tags of one printing say. The print run knows the year, the location, who and when.
        Schema::create('forgotten_angels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('print_run_id')->unique()->constrained()->restrictOnDelete();
            $table->string('gender')->nullable();
            $table->unsignedSmallInteger('age_from');
            // Only for a range, such as 6 to 8.
            $table->unsignedSmallInteger('age_to')->nullable();
            $table->string('wish');
            $table->timestamps();
        });

        // One row for each copy on paper, with the code in its barcode.
        Schema::create('forgotten_angel_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('forgotten_angel_id')->index()->constrained()->restrictOnDelete();
            $table->string('tag_code')->unique();
            // When the gift came back, and who received it.
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('forgotten_angel_tags');
        Schema::dropIfExists('forgotten_angels');
    }
};
