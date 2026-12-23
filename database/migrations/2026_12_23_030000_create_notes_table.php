<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            // What the note is about: a family or a child, so one of these is always empty.
            $table->foreignId('family_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->foreignId('child_id')->nullable()->index()->constrained('children')->cascadeOnDelete();
            // When it was written, such as "registration". See App\Enums\NoteType.
            $table->string('type');
            $table->text('body');
            // Who wrote it.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        // Everything so far was written on the registration form, which now has one note per family and per child.
        foreach (DB::table('families')->whereNotNull('notes')->where('notes', '!=', '')->orderBy('id')->get() as $family) {
            DB::table('notes')->insert([
                'family_id' => $family->id,
                'type' => 'registration',
                'body' => $family->notes,
                'created_at' => $family->created_at,
                'updated_at' => $family->updated_at,
            ]);
        }

        foreach (DB::table('child_notes')->orderBy('id')->get()->groupBy('child_id') as $childId => $notes) {
            DB::table('notes')->insert([
                'child_id' => $childId,
                'type' => 'registration',
                'body' => $notes->pluck('body')->join("\n"),
                'user_id' => $notes->first()->user_id,
                'created_at' => $notes->first()->created_at,
                'updated_at' => $notes->last()->updated_at,
            ]);
        }

        Schema::drop('child_notes');
        Schema::table('families', fn (Blueprint $table) => $table->dropColumn('notes'));
    }

    public function down(): void
    {
        Schema::table('families', fn (Blueprint $table) => $table->text('notes')->nullable());
        Schema::create('child_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->index()->constrained('children')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        foreach (DB::table('notes')->orderBy('id')->get() as $note) {
            if ($note->child_id) {
                DB::table('child_notes')->insert([
                    'child_id' => $note->child_id, 'user_id' => $note->user_id, 'body' => $note->body,
                    'created_at' => $note->created_at, 'updated_at' => $note->updated_at,
                ]);
            } else {
                $earlier = DB::table('families')->where('id', $note->family_id)->value('notes');
                DB::table('families')->where('id', $note->family_id)
                    ->update(['notes' => $earlier ? "{$earlier}\n{$note->body}" : $note->body]);
            }
        }

        Schema::drop('notes');
    }
};
