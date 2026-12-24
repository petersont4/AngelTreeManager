<?php

namespace App\Models;

use App\Support\Barcode;
use Database\Factories\PrintRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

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
 * Bag tags have runs of their own, without a location: one page per household. Their codes start with
 * BAG, so scanning tells a bag from a gift.
 *
 * So do Forgotten Angel tags, for spare gifts: the same tag, in as many copies as needed. Their
 * codes start with FA.
 *
 * Leftover tags that move to another location get a run there too, without being printed. The code stays
 * the same, because it is the same paper. See forMove().
 *
 * A run that was started by mistake is cancelled, not deleted.
 */
#[Fillable(['program_year_id', 'location_id', 'user_id'])]
class PrintRun extends Model
{
    /** @use HasFactory<PrintRunFactory> */
    use HasFactory;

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

    /**
     * The location where these tags were left over, when they were moved instead of printed.
     *
     * @return BelongsTo<Location, $this>
     */
    public function movedFrom(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'moved_from_id');
    }

    public function isMove(): bool
    {
        return $this->moved_from_id !== null;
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
     * The households whose bag tags are in this run.
     *
     * @return BelongsToMany<Household, $this>
     */
    public function households(): BelongsToMany
    {
        return $this->belongsToMany(Household::class)->withPivot('tag_code');
    }

    /**
     * What the tags say, when these are Forgotten Angel tags.
     *
     * @return HasOne<ForgottenAngel, $this>
     */
    public function forgottenAngel(): HasOne
    {
        return $this->hasOne(ForgottenAngel::class);
    }

    /** @return HasManyThrough<ForgottenAngelTag, ForgottenAngel, $this> */
    public function forgottenAngelTags(): HasManyThrough
    {
        return $this->hasManyThrough(ForgottenAngelTag::class, ForgottenAngel::class);
    }

    public function isForBags(): bool
    {
        return $this->location_id === null;
    }

    /**
     * Record that these households' bag tags are being printed.
     *
     * @param  Collection<int, Household>  $households
     */
    public static function startBags(ProgramYear $year, User $user, Collection $households): self
    {
        return DB::transaction(function () use ($year, $user, $households) {
            $run = self::create(['program_year_id' => $year->id, 'user_id' => $user->id]);

            $run->households()->attach($households->mapWithKeys(fn (Household $household) => [$household->id => ['tag_code' => Barcode::newCode('BAG')]]));

            return $run;
        });
    }

    /**
     * Print a bag tag for every household that has none yet.
     *
     * @return self|null Null when every finished registration has one.
     */
    public static function startWithNewBags(ProgramYear $year, User $user): ?self
    {
        return DB::transaction(function () use ($year, $user) {
            // Lock the year, so two people printing together cannot both take the same households.
            ProgramYear::query()->lockForUpdate()->findOrFail($year->id);

            $households = $year->households()->withoutBagTag()->orderBy('number')->get();

            return $households->isEmpty() ? null : self::startBags($year, $user, $households);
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

            $wishes->loadMissing('child');
            $run->wishes()->attach($wishes->mapWithKeys(fn (Wish $wish) => [$wish->id => [
                'tag_code' => Barcode::newCode(),
                'printed_details' => json_encode($wish->tagDetails()),
            ]]));

            // More tags are out there now.
            $year->reopenLocation($location);

            return $run;
        });
    }

    /**
     * Record that copies of a new Forgotten Angel tag are being printed for a location.
     *
     * @param  array{gender: ?string, age: string, wish: string}  $details
     */
    public static function startForgottenAngels(ProgramYear $year, Location $location, User $user, array $details, int $copies): self
    {
        return DB::transaction(function () use ($year, $location, $user, $details, $copies) {
            $run = self::create([
                'program_year_id' => $year->id,
                'location_id' => $location->id,
                'user_id' => $user->id,
            ]);

            $run->forgottenAngel()->create($details)->tags()->createMany(
                array_map(fn () => ['tag_code' => Barcode::newCode(ForgottenAngelTag::CODE_PREFIX)], range(1, $copies)),
            );

            // More tags are out there now.
            $year->reopenLocation($location);

            return $run;
        });
    }

    /**
     * The run to add a leftover tag to when it moves to another location. Tags that one person moves between
     * the same two locations on one day share a run, so the print log doesn't get a line for every scan.
     *
     * @param  self  $copy  The copy that was left over.
     * @param  ForgottenAngel|null  $angel  What it says, when it is a Forgotten Angel tag. All tags in such a run say the same.
     */
    public static function forMove(self $copy, Location $to, User $user, ?ForgottenAngel $angel = null): self
    {
        $says = $angel?->only(['gender', 'age', 'wish']);

        $run = self::query()
            ->where([
                'program_year_id' => $copy->program_year_id,
                'location_id' => $to->id,
                'moved_from_id' => $copy->location_id,
                'user_id' => $user->id,
            ])
            // The newest run of a tag is where it is now, so it has to be a later one.
            ->where('id', '>', $copy->id)
            ->where('created_at', '>=', today())
            ->when(
                $says,
                fn (Builder $query) => $query->whereHas('forgottenAngel', fn (Builder $query) => $query->where($says)),
                fn (Builder $query) => $query->whereDoesntHave('forgottenAngel'),
            )
            ->first();

        if ($run === null) {
            $run = new self(['program_year_id' => $copy->program_year_id, 'location_id' => $to->id, 'user_id' => $user->id]);
            $run->forceFill(['moved_from_id' => $copy->location_id])->save();

            if ($says) {
                $run->forgottenAngel()->create($says);
            }
        }

        $run->programYear->reopenLocation($to);

        return $run;
    }

    /** When the last tag of a move is taken back, nothing is left to record. */
    public function deleteEmptyMove(): void
    {
        if ($this->isMove() && $this->wishes()->doesntExist() && $this->forgottenAngelTags()->doesntExist()) {
            $this->forgottenAngel()->delete();
            $this->delete();
        }
    }

    /**
     * Print up to this many pending tags: not printed yet, or needing a reprint.
     *
     * @return self|null Null when there are no pending tags that can go to the location.
     */
    public static function startWithPendingTags(ProgramYear $year, Location $location, User $user, int $limit): ?self
    {
        return DB::transaction(function () use ($year, $location, $user, $limit) {
            // Lock the year, so two people printing together cannot both take the same tags.
            ProgramYear::query()->lockForUpdate()->findOrFail($year->id);

            $wishes = Wish::pendingTagsFor($year, $location)->take($limit);

            return $wishes->isEmpty() ? null : self::start($year, $location, $user, $wishes);
        });
    }

    /**
     * Why a printed code should no longer be in use, or null when it is the newest one.
     * An appointment card's code is never outdated, because those are not reprinted.
     */
    public static function whyOutdated(Wish|Household $printed, string $code): ?string
    {
        $runs = $printed->allPrintRuns;
        $run = $runs->first(fn (self $run) => $run->pivot->tag_code === Barcode::plain($code));
        $newest = $runs->first(fn (self $run) => ! $run->isCancelled());

        return match (true) {
            $run === null, $run->is($newest) => null,
            $run->isCancelled() => 'This tag\'s printing was cancelled.',
            default => "This is an old tag. It was printed again on {$newest->created_at->format('M j, Y')}.",
        };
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
            ->with('child.household.programYear')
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
