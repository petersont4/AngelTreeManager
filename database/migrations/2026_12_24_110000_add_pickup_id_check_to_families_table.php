<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('families', function (Blueprint $table) {
            // On pickup day. The id_checked column is about the interview.
            $table->dateTime('pickup_id_checked_at')->nullable();
            $table->foreignId('pickup_id_checked_by')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('families', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pickup_id_checked_by');
            $table->dropColumn('pickup_id_checked_at');
        });
    }
};
