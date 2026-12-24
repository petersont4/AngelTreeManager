<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A location taking part in a program year. It is finished once its leftover tags are scanned,
 * see ProgramYear::finishLocation(). Only then is it known how many tags were taken there.
 */
class LocationYear extends Pivot
{
    protected $table = 'location_program_year';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function finishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'finished_by');
    }
}
