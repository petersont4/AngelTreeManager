<?php

namespace App\Models;

use Database\Factories\ProgramYearFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * One run of the angel tree program. Families, children and tags will belong to
 * a program year, so starting a new year leaves the old records untouched.
 *
 * is_current is not fillable on purpose: use makeCurrent().
 */
#[Fillable(['year', 'registration_opens_on', 'registration_closes_on', 'return_deadline', 'appointment_minutes', 'families_per_appointment'])]
class ProgramYear extends Model
{
    /** @use HasFactory<ProgramYearFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'registration_opens_on' => 'date',
            'registration_closes_on' => 'date',
            'return_deadline' => 'date',
            'appointment_minutes' => 'integer',
            'families_per_appointment' => 'integer',
            'is_current' => 'boolean',
        ];
    }

    /** @return HasMany<PickupDay, $this> */
    public function pickupDays(): HasMany
    {
        return $this->hasMany(PickupDay::class)->orderBy('date')->orderBy('opens_at');
    }

    /** @return BelongsToMany<Location, $this> */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class);
    }

    public static function current(): ?self
    {
        return self::query()->where('is_current', true)->first();
    }

    /** Make this the year the program is working on, in place of any other. */
    public function makeCurrent(): void
    {
        DB::transaction(function () {
            self::query()->where('is_current', true)->whereKeyNot($this->getKey())->update(['is_current' => false]);

            $this->forceFill(['is_current' => true])->save();
        });
    }
}
