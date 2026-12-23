<?php

use App\Support\Phone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['families', 'household_members'] as $table) {
            DB::table($table)->whereNotNull('phone')->select(['id', 'phone'])->eachById(function (object $row) use ($table) {
                DB::table($table)->where('id', $row->id)->update(['phone' => Phone::format($row->phone)]);
            });
        }
    }

    /** The numbers are the same, only written differently, so there is nothing to undo. */
    public function down(): void {}
};
