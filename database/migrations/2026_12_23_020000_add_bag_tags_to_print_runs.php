<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A print run can also be for bag tags: one page per family, which stay with the organization. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_runs', function (Blueprint $table) {
            // Empty for bag tags, because they are not sent anywhere.
            $table->foreignId('location_id')->nullable()->change();
        });

        // The bag tags in a run, each with its own barcode.
        Schema::create('family_print_run', function (Blueprint $table) {
            $table->foreignId('print_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_id')->index()->constrained()->restrictOnDelete();
            $table->string('tag_code')->unique();
            $table->primary(['print_run_id', 'family_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_print_run');

        DB::table('print_runs')->whereNull('location_id')->delete();

        Schema::table('print_runs', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable(false)->change();
        });
    }
};
