<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_settings', function (Blueprint $table) {
            $table->id();
            $table->string('color_scheme');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // Empty means the site's default colors.
            $table->string('color_scheme')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('color_scheme');
        });

        Schema::dropIfExists('site_settings');
    }
};
