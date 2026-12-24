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
 * Leftover copies that moved to another location get a record there too, see ForgottenAngelTag::move().
 */
#[Fillable(['gender', 'age', 'wish'])]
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

    /** Who the gift is for, as on the tag: "Girl, 6 to 8" or "Boy, teen". The age is as it was typed. */
    public function person(): string
    {
        if ($this->gender !== null) {
            return "{$this->gender->getLabel()}, {$this->age}";
        }

        // A number alone would not say what it is.
        return ctype_digit($this->age[0]) ? "Age {$this->age}" : ucfirst($this->age);
    }

    /** @param  Builder<self>  $query */
    public function scopeForYear(Builder $query, ProgramYear $year): void
    {
        $query->whereRelation('printRun', 'program_year_id', $year->id);
    }

    /**
     * Those with copies that are still out. A cancelled printing was never put out.
     *
     * @param  Builder<self>  $query
     */
    public function scopeStillOut(Builder $query): void
    {
        $query
            ->whereRelation('printRun', 'cancelled_at', null)
            ->whereHas('tags', fn (Builder $query) => $query->stillOut());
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
        $digits = "'0', '1', '2', '3', '4', '5', '6', '7', '8', '9'";

        $query
            ->orderBy(DB::raw("coalesce(gender, '')"), $direction)
            // The age is text, where 10 would come before 6. So words go first, then one digit, then two.
            ->orderBy(DB::raw("case when substr(age, 1, 1) not in ({$digits}) then 0 when substr(age, 2, 1) not in ({$digits}) then 1 else 2 end"), $direction)
            ->orderBy(DB::raw('lower(age)'), $direction);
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
