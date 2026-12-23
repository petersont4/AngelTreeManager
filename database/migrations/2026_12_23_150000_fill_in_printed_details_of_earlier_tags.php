<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tags printed before their details were saved have nothing to compare with. Take what the
 * records say now as what was printed, so a change from here on is noticed for them too.
 */
return new class extends Migration
{
    public function up(): void
    {
        $tags = DB::table('print_run_wish')
            ->join('wishes', 'wishes.id', '=', 'print_run_wish.wish_id')
            ->join('children', 'children.id', '=', 'wishes.child_id')
            ->whereNull('print_run_wish.printed_details')
            ->get([
                'print_run_wish.tag_code', 'wishes.description', 'children.shirt_size', 'children.pants_size',
                'children.shoe_size', 'children.gender', 'children.birthday',
            ]);

        foreach ($tags as $tag) {
            // The same keys as Wish::tagDetails().
            DB::table('print_run_wish')->where('tag_code', $tag->tag_code)->update(['printed_details' => json_encode([
                'wish' => $tag->description,
                'shirt' => $tag->shirt_size,
                'pants' => $tag->pants_size,
                'shoes' => $tag->shoe_size,
                'gender' => $tag->gender,
                'birthday' => $tag->birthday === null ? null : Carbon::parse($tag->birthday)->format('Y-m-d'),
            ])]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the column itself belongs to the migration before this one.
    }
};
