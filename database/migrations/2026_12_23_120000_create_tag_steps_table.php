<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What happened to a tag after it was printed: one row for each step, with who did it and when. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tag_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wish_id')->index()->constrained()->restrictOnDelete();
            // Which printed copy of the tag was scanned.
            $table->foreignId('print_run_id')->index()->constrained()->restrictOnDelete();
            // One of App\Enums\TagStepType. Text, so more steps can be added without changing the table.
            $table->string('step');
            // Who scanned it.
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_steps');
    }
};
