<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tags printed together for one location: the print log. Printing a tag again
 * adds it to a new run, so a tag's runs say how often it was printed, when, by
 * whom, and where it went.
 *
 * Every printed tag gets its own tag_code, kept in the print_run_wish table. It
 * is what the barcode holds, so a reprint can be told apart from the tag it
 * replaces. It is random, so scanning it tells a donor nothing, not even that
 * the child has a second tag.
 *
 * Bag tags have runs of their own, without a location: one page per family.
 *
 * A run that was started by mistake is cancelled, not deleted.
 */
#[Fillable(['program_year_id', 'location_id', 'user_id'])]
class PrintRun extends Model
{
    public const TAGS_PER_SHEET = 3;

    /** Letters and digits that are hard to mix up when typed by hand: no 0, O, 1, I or L. */
    private const CODE_CHARACTERS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    /** About 850 billion are possible, and the database refuses a duplicate. */
    public static function newTagCode(): string
    {
        return collect(range(1, 8))
            ->map(fn () => self::CODE_CHARACTERS[random_int(0, strlen(self::CODE_CHARACTERS) - 1)])
            ->join('');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cancelled_at' => 'datetime',
        ];
    }

    /** Bag codes start with BAG, so scanning tells a bag from a gift. */
    public static function newBagCode(): string
    {
        return 'BAG'.self::newTagCode();
    }

    /** A code as it is printed under the barcode, such as K7QM-4XWP or BAG-K7QM-4XWP. */
    public static function readableCode(string $code): string
    {
        return ltrim(preg_replace('/(.{4})(.{4})$/', '-$1-$2', $code), '-');
    }

    /** The code as the barcode holds it, from what someone typed. */
    public static function plainCode(string $code): string
    {
        return Str::of($code)->upper()->remove([' ', '-'])->toString();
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
        return $this->belongsToMany(Wish::class)->withPivot('tag_code');
    }

    /**
     * The families whose bag tags are in this run.
     *
     * @return BelongsToMany<Family, $this>
     */
    public function families(): BelongsToMany
    {
        return $this->belongsToMany(Family::class)->withPivot('tag_code');
    }

    public function isForBags(): bool
    {
        return $this->location_id === null;
    }

    /**
     * Record that these families' bag tags are being printed.
     *
     * @param  Collection<int, Family>  $families
     */
    public static function startBags(ProgramYear $year, User $user, Collection $families): self
    {
        return DB::transaction(function () use ($year, $user, $families) {
            $run = self::create(['program_year_id' => $year->id, 'user_id' => $user->id]);

            $run->families()->attach($families->mapWithKeys(fn (Family $family) => [$family->id => ['tag_code' => self::newBagCode()]]));

            return $run;
        });
    }

    /**
     * Print up to this many bag tags for families that have none yet.
     *
     * @return self|null Null when every finished registration has one.
     */
    public static function startWithNewBags(ProgramYear $year, User $user, int $limit): ?self
    {
        return DB::transaction(function () use ($year, $user, $limit) {
            // Lock the year, so two people printing together cannot both take the same families.
            ProgramYear::query()->lockForUpdate()->findOrFail($year->id);

            $families = $year->families()->withoutBagTag()->orderBy('number')->limit($limit)->get();

            return $families->isEmpty() ? null : self::startBags($year, $user, $families);
        });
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

            $run->wishes()->attach($wishes->mapWithKeys(fn (Wish $wish) => [$wish->id => ['tag_code' => self::newTagCode()]]));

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
