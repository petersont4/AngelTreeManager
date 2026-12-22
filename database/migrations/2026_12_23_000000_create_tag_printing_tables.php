<?php

use App\Models\PrintRun;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The random code in the tag's barcode. The next migration moves it to print_run_wish.
        Schema::table('wishes', function (Blueprint $table) {
            $table->string('tag_code')->nullable()->unique();
        });

        DB::table('wishes')->orderBy('id')->each(function (object $wish) {
            DB::table('wishes')->where('id', $wish->id)->update(['tag_code' => PrintRun::newTagCode()]);
        });

        // One row each time tags are printed.
        Schema::create('print_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_year_id')->index()->constrained()->restrictOnDelete();
            // Where the tags went.
            $table->foreignId('location_id')->index()->constrained()->restrictOnDelete();
            // Who printed them.
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        // Which tags were in it. A printed tag is history, so its wish can no longer be deleted.
        Schema::create('print_run_wish', function (Blueprint $table) {
            $table->foreignId('print_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wish_id')->index()->constrained()->restrictOnDelete();
            $table->primary(['print_run_id', 'wish_id']);
        });

        // One row with the measurements of the perforated paper, in inches.
        Schema::create('tag_layouts', function (Blueprint $table) {
            $table->id();
            $table->decimal('top', 5, 3);
            $table->decimal('left', 5, 3);
            $table->decimal('width', 5, 3);
            $table->decimal('height', 5, 3);
            $table->decimal('gap', 5, 3);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tag_layouts');
        Schema::dropIfExists('print_run_wish');
        Schema::dropIfExists('print_runs');

        Schema::table('wishes', function (Blueprint $table) {
            $table->dropUnique(['tag_code']);
            $table->dropColumn('tag_code');
        });
    }
};
