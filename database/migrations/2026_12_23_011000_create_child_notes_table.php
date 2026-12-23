<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('child_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->index()->constrained('children')->cascadeOnDelete();
            // Who wrote it.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('body');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('child_notes');
    }
};
