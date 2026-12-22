<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Tags printed together for one location: the print log. Printing a tag again
 * adds it to a new run, so a tag's runs say how often it was printed, when, by
 * whom, and where it went.
 *
 * A run that was started by mistake is cancelled, not deleted.
 */
#[Fillable(['program_year_id', 'location_id', 'user_id'])]
class PrintRun extends Model
{
    public const TAGS_PER_SHEET = 3;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ProgramYear, $this> */
    public function programYear(): BelongsTo
    {
        return $this->belongsTo(ProgramYear::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Wish, $this> */
    public function wishes(): BelongsToMany
    {
        return $this->belongsToMany(Wish::class);
    }

    /**
     * Record that these tags are being printed for a location.
     *
     * @param  Collection<int, Wish>  $wishes
     */
    public static function start(ProgramYear $year, Location $location, User $user, Collection $wishes): self
    {
        return DB::transaction(function () use ($year, $location, $user, $wishes) {
            $run = self::create([
                'program_year_id' => $year->id,
                'location_id' => $location->id,
                'user_id' => $user->id,
            ]);

            $run->wishes()->attach($wishes->modelKeys());

            return $run;
        });
    }

    /**
     * Print up to this many tags that were never printed before.
     *
     * @return self|null Null when there are no new tags that can go to the location.
     */
    public static function startWithNewTags(ProgramYear $year, Location $location, User $user, int $limit): ?self
    {
        return DB::transaction(function () use ($year, $location, $user, $limit) {
            // Lock the year, so two people printing together cannot both take the same tags.
            ProgramYear::query()->lockForUpdate()->findOrFail($year->id);

            $wishes = Wish::newTagsFor($year, $location)->take($limit);

            return $wishes->isEmpty() ? null : self::start($year, $location, $user, $wishes);
        });
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** Take the run back, as if its tags were not printed this time. It stays in the log. */
    public function cancel(): void
    {
        $this->forceFill(['cancelled_at' => now()])->save();
    }

    /**
     * The tags as they go on paper. Two tags of one child never share a sheet,
     * which can leave part of a sheet empty.
     *
     * @return list<list<Wish>>
     */
    public function sheets(): array
    {
        $wishes = $this->wishes()
            ->with('child.family.programYear')
            ->get()
            ->sortBy(fn (Wish $wish) => [$wish->position, $wish->child->number]);

        $sheets = [];

        foreach ($wishes as $wish) {
            foreach ($sheets as $index => $sheet) {
                if (count($sheet) < self::TAGS_PER_SHEET && ! in_array($wish->child_id, array_column($sheet, 'child_id'))) {
                    $sheets[$index][] = $wish;

                    continue 2;
                }
            }

            $sheets[] = [$wish];
        }

        return $sheets;
    }
}
