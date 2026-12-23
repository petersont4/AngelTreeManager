<?php

namespace App\Models;

use App\Enums\Gender;
use Database\Factories\ForgottenAngelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * What a set of "Forgotten Angel" tags says, such as "Girl, 6 to 8, Art set". They ask for spare
 * gifts: for tags that never came back, children who show up on pickup day, or bags without enough
 * in them. No child or household is linked to them.
 *
 * Every printing is a record of its own, made by PrintRun::startForgottenAngels(). The print run
 * has the year, the location, who printed it and when. Each copy on paper is a ForgottenAngelTag.
 */
#[Fillable(['gender', 'age_from', 'age_to', 'wish'])]
class ForgottenAngel extends Model
{
    /** @use HasFactory<ForgottenAngelFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'age_from' => 'integer',
            'age_to' => 'integer',
        ];
    }

    /** @return BelongsTo<PrintRun, $this> */
    public function printRun(): BelongsTo
    {
        return $this->belongsTo(PrintRun::class);
    }

    /** @return HasMany<ForgottenAngelTag, $this> */
    public function tags(): HasMany
    {
        return $this->hasMany(ForgottenAngelTag::class)->orderBy('id');
    }

    /** Who the gift is for, as on the tag: "Girl, 6 to 8", "Boy, age 7" or "Ages 6 to 8". */
    public function person(): string
    {
        $gender = $this->gender?->getLabel();

        if ($this->age_to !== null && $this->age_to !== $this->age_from) {
            return $gender === null ? "Ages {$this->age_from} to {$this->age_to}" : "{$gender}, {$this->age_from} to {$this->age_to}";
        }

        $age = $this->age_from === 0 ? 'under 1' : "age {$this->age_from}";

        return $gender === null ? ucfirst($age) : "{$gender}, {$age}";
    }

    /** @param  Builder<self>  $query */
    public function scopeForYear(Builder $query, ProgramYear $year): void
    {
        $query->whereRelation('printRun', 'program_year_id', $year->id);
    }

    /**
     * Those with copies that did not come back. A cancelled printing was never put out.
     *
     * @param  Builder<self>  $query
     */
    public function scopeStillOut(Builder $query): void
    {
        $query
            ->whereRelation('printRun', 'cancelled_at', null)
            ->whereHas('tags', fn (Builder $query) => $query->whereNull('received_at'));
    }

    /**
     * By the name of the location they went to.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByLocation(Builder $query, string $direction = 'asc'): void
    {
        $query->orderBy(Location::query()
            ->selectRaw('lower(locations.name)')
            ->join('print_runs', 'print_runs.location_id', '=', 'locations.id')
            ->whereColumn('print_runs.id', 'forgotten_angels.print_run_id'), $direction);
    }

    /**
     * In the order of person(): the ones without a gender first, then boys, then girls, each by age.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByPerson(Builder $query, string $direction = 'asc'): void
    {
        $query
            ->orderBy(DB::raw("coalesce(gender, '')"), $direction)
            ->orderBy('age_from', $direction)
            ->orderBy(DB::raw('coalesce(age_to, age_from)'), $direction);
    }

    /**
     * Find tags by wish, or by the code under the barcode.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereLike('wish', "%{$search}%")
            ->orWhereHas('tags', fn (Builder $query) => $query->whereCode($search)));
    }
}
