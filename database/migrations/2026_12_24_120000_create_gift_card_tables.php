<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a family gets, by how many people are in it. Part of the yearly setup.
        Schema::create('gift_card_amounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_year_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('people');
            $table->decimal('amount', 8, 2);
            $table->timestamps();

            $table->index(['program_year_id', 'people']);
        });

        // The card a family got. It has its own table so that lists of families don't load the signatures.
        Schema::create('gift_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 8, 2);
            $table->string('last_four', 4);
            // A PNG picture, written as a data: address.
            $table->text('signature');
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
        Schema::dropIfExists('gift_card_amounts');
    }
};
