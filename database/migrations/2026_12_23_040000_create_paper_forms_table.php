<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('paper_forms', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            // The forms that were printed together.
            $table->ulid('batch')->index();
            // Who printed it.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            // Empty until staff give the paper to a family. A family has one at a time.
            $table->foreignId('family_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paper_forms');
    }
};
