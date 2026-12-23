<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Remembers what each printed tag said, so a tag that no longer matches the child can be found. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_run_wish', function (Blueprint $table) {
            // See Wish::tagDetails(). Empty for tags printed before this was recorded.
            $table->json('printed_details')->nullable();
            // The changed details that staff decided are not worth a reprint.
            $table->json('accepted_details')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('accepted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('print_run_wish', function (Blueprint $table) {
            $table->dropConstrainedForeignId('accepted_by');
            $table->dropColumn(['printed_details', 'accepted_details', 'accepted_at']);
        });
    }
};
