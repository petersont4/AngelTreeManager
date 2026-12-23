<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('paper_forms', function (Blueprint $table) {
            $table->dropUnique(['family_id']);
            $table->index('family_id');
        });
    }

    public function down(): void
    {
        // Back to one each: keep the newest.
        $newest = DB::table('paper_forms')->whereNotNull('family_id')->groupBy('family_id')->selectRaw('max(id) as id')->pluck('id');
        DB::table('paper_forms')->whereNotIn('id', $newest)->update(['family_id' => null]);

        Schema::table('paper_forms', function (Blueprint $table) {
            $table->dropIndex(['family_id']);
            $table->unique('family_id');
        });
    }
};
