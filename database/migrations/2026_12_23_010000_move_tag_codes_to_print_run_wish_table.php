<?php

use App\Models\PrintRun;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Every printing of a tag has its own barcode, so a reprint can be told apart from the tag it replaces. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_run_wish', function (Blueprint $table) {
            $table->string('tag_code')->nullable()->unique();
        });

        // Tags printed before this change shared one code. The newest printing keeps it.
        $codes = DB::table('wishes')->pluck('tag_code', 'id');

        foreach (DB::table('print_run_wish')->orderByDesc('print_run_id')->get() as $tag) {
            DB::table('print_run_wish')
                ->where('print_run_id', $tag->print_run_id)
                ->where('wish_id', $tag->wish_id)
                ->update(['tag_code' => $codes->pull($tag->wish_id) ?? PrintRun::newTagCode()]);
        }

        Schema::table('print_run_wish', function (Blueprint $table) {
            $table->string('tag_code')->nullable(false)->change();
        });

        Schema::table('wishes', function (Blueprint $table) {
            $table->dropUnique(['tag_code']);
            $table->dropColumn('tag_code');
        });
    }

    public function down(): void
    {
        Schema::table('wishes', function (Blueprint $table) {
            $table->string('tag_code')->nullable()->unique();
        });

        DB::table('wishes')->orderBy('id')->each(function (object $wish) {
            DB::table('wishes')->where('id', $wish->id)->update(['tag_code' => PrintRun::newTagCode()]);
        });

        Schema::table('print_run_wish', function (Blueprint $table) {
            $table->dropUnique(['tag_code']);
            $table->dropColumn('tag_code');
        });
    }
};
