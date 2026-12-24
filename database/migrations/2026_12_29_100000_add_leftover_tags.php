<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * For the tags that are left over when a location is finished. A gift tag that was not taken
 * gets a row in tag_steps, which needs no new column.
 *
 * A leftover tag can move to another location. The same paper then gets a second row in the
 * print log, with the same code, so a code is no longer unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Filled in when these tags were not printed, but moved here from another location.
        Schema::table('print_runs', function (Blueprint $table) {
            $table->foreignId('moved_from_id')->nullable()->constrained('locations')->restrictOnDelete();
        });

        foreach (['print_run_wish', 'forgotten_angel_tags'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropUnique(['tag_code']);
                $table->index('tag_code');
            });
        }

        // When the leftover tags of a location were all scanned, and who said so.
        Schema::table('location_program_year', function (Blueprint $table) {
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('finished_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        // When a copy was scanned as left over, and who did it.
        Schema::table('forgotten_angel_tags', function (Blueprint $table) {
            $table->timestamp('not_taken_at')->nullable();
            $table->foreignId('not_taken_by')->nullable()->constrained('users')->restrictOnDelete();
        });
    }

    /** Only works while no tag has moved, because a code has to be unique again. */
    public function down(): void
    {
        Schema::table('forgotten_angel_tags', function (Blueprint $table) {
            $table->dropConstrainedForeignId('not_taken_by');
            $table->dropColumn('not_taken_at');
        });

        Schema::table('location_program_year', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finished_by');
            $table->dropColumn('finished_at');
        });

        foreach (['print_run_wish', 'forgotten_angel_tags'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropIndex(['tag_code']);
                $table->unique('tag_code');
            });
        }

        Schema::table('print_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moved_from_id');
        });
    }
};
