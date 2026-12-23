<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Matching families with earlier years is left for later. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->dropForeign(['previous_family_id']);
            $table->dropIndex(['previous_family_id']);
            $table->dropColumn(['previous_family_id', 'earlier_family_checked']);
        });

        Schema::table('children', function (Blueprint $table) {
            $table->dropForeign(['previous_child_id']);
            $table->dropIndex(['previous_child_id']);
            $table->dropColumn('previous_child_id');
        });
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->foreignId('previous_family_id')->nullable()->index()->constrained('families')->nullOnDelete();
            $table->boolean('earlier_family_checked')->default(false);
        });

        Schema::table('children', function (Blueprint $table) {
            $table->foreignId('previous_child_id')->nullable()->index()->constrained('children')->nullOnDelete();
        });
    }
};
