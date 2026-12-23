<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/** For a record with the columns address, address_2, city, state and zip. */
trait HasAddress
{
    /** The whole address on one line. */
    protected function fullAddress(): Attribute
    {
        return Attribute::get(fn () => collect([
            $this->address, $this->address_2, $this->city, trim("{$this->state} {$this->zip}"),
        ])->filter()->join(', '));
    }
}
