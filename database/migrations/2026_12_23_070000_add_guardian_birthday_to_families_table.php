<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', fn (Blueprint $table) => $table->date('guardian_birthday')->nullable());
    }

    public function down(): void
    {
        Schema::table('families', fn (Blueprint $table) => $table->dropColumn('guardian_birthday'));
    }
};
