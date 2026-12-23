<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            // When the family's bag was checked and found complete, and by whom.
            $table->timestamp('bag_ready_at')->nullable();
            $table->foreignId('bag_ready_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        Schema::table('wishes', function (Blueprint $table) {
            // When something else was put in the bag because the tag did not come back, and who confirmed it.
            $table->timestamp('substituted_at')->nullable();
            $table->foreignId('substituted_by')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('wishes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('substituted_by');
            $table->dropColumn('substituted_at');
        });

        Schema::table('families', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bag_ready_by');
            $table->dropColumn('bag_ready_at');
        });
    }
};
