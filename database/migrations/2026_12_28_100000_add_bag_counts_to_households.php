<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            // What to bring out for the household. These mean nothing until its bag is marked ready.
            $table->unsignedSmallInteger('bag_count')->default(1);
            $table->unsignedSmallInteger('bike_count')->default(0);
            $table->unsignedSmallInteger('scooter_count')->default(0);
            $table->unsignedSmallInteger('large_box_count')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->dropColumn(['bag_count', 'bike_count', 'scooter_count', 'large_box_count']);
        });
    }
};
