<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\TagStepType;
use App\Support\Barcode;
use Database\Factories\WishFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One thing a child is hoping for. Each wish is one tag, so the "Tags" screens
 * work with this model.
 * Each time it is printed it gets a new barcode, see App\Models\PrintRun.
 */
#[Fillable(['position', 'description'])]
class Wish extends Model
{
    /** @use HasFactory<WishFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'substituted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Child, $this> */
    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    /**
     * The times this tag was printed, newest first.
     *
     * @return BelongsToMany<PrintRun, $this>
     */
    public function printRuns(): BelongsToMany
    {
        return $this->allPrintRuns()->whereNull('cancelled_at');
    }

    /** @return BelongsToMany<PrintRun, $this> */
    public function allPrintRuns(): BelongsToMany
    {
        return $this->belongsToMany(PrintRun::class)
            ->withPivot('tag_code', 'printed_details', 'accepted_details')
            ->latest('print_runs.id');
    }

    /**
     * What the tag says about the child, as it is now. Saved with every printing, to notice later
     * that the paper no longer matches. The birthday stands for the age, which goes up by itself.
     *
     * @return array<string, ?string>
     */
    public function tagDetails(): array
    {
        return [
            'wish' => $this->description,
            'shirt' => $this->child->shirt_size,
            'pants' => $this->child->pants_size,
            'shoes' => $this->child->shoe_size,
            'gender' => $this->child->gender?->value,
            'birthday' => $this->child->birthday?->format('Y-m-d'),
        ];
    }

    /**
     * What is different from the newest printed tag, such as "Shirt: Youth S, now Youth M".
     *
     * Empty when nothing is, and when staff said the difference doesn't matter.
     *
     * @return array<string>
     */
    public function changesSincePrinted(): array
    {
        $run = $this->printRuns->first();
        $printed = $run?->pivot->accepted_details ?? $run?->pivot->printed_details;

        if ($printed === null) {
            return [];
        }

        $old = $this->tagWording(json_decode($printed, true), $run->created_at);
        $new = $this->tagWording($this->tagDetails(), $run->created_at);

        return collect($new)
            ->filter(fn (string $value, string $label) => $value !== $old[$label])
            ->map(fn (string $value, string $label) => "{$label}: {$old[$label]}, now {$value}")
            ->values()
            ->all();
    }

    /**
     * True when the paper no longer matches the child's record and the tag has to be printed again
     * for that. One record's version of scopeOutdated().
     */
    public function isOutdated(): bool
    {
        return $this->receivedStep() === null
            && ! $this->isSubstituted()
            && $this->child->household->programYear->is_current
            && $this->changesSincePrinted() !== [];
    }

    /** Who marked the tag for a reprint and what changed after printing. Null when it doesn't need a reprint. */
    public function reprintNote(): ?string
    {
        $step = $this->needsReprintStep();

        $lines = [
            ...($step === null ? [] : ["{$step->user->name}, {$step->created_at->format('M j')}"]),
            ...($this->isOutdated() ? $this->changesSincePrinted() : []),
        ];

        return $lines === [] ? null : implode('; ', $lines);
    }

    /**
     * The details in words. Ages are worked out for the day of printing, so
     * having a birthday does not count as a change, but correcting one does.
     *
     * @param  array<string, ?string>  $details
     * @return array<string, string>
     */
    private function tagWording(array $details, Carbon $printedAt): array
    {
        $birthday = $details['birthday'];

        return array_map(fn (int|string|null $value) => (string) ($value ?? 'none'), [
            'Wish' => $details['wish'],
            'Shirt' => $details['shirt'],
            'Pants' => $details['pants'],
            'Shoes' => $details['shoes'],
            'Gender' => Gender::tryFrom($details['gender'] ?? '')?->getLabel(),
            'Age' => $birthday === null ? null : $this->child->household->programYear->ageOf(Carbon::parse($birthday), $printedAt),
        ]);
    }

    /**
     * Leave the printed tag as it is, although the child's details changed. After
     * a later change it needs a reprint again.
     */
    public function acceptPrintedTag(User $user): void
    {
        $this->printRuns()->updateExistingPivot($this->printRuns->first()->id, [
            'accepted_details' => json_encode($this->tagDetails()),
            'accepted_by' => $user->id,
            'accepted_at' => now(),
        ]);

        $this->unsetRelation('printRuns');
    }

    /**
     * What happened to this tag after it was printed, newest first.
     *
     * @return HasMany<TagStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(TagStep::class)->whereNull('cancelled_at')->latest('id');
    }

    /** Find a tag by the code on any copy of it that was ever printed. */
    public static function findByTagCode(string $code): ?self
    {
        return self::query()
            ->whereCode($code)
            ->first();
    }

    /** Who received the gift, and when. Null while it is not back. It counts whichever copy of the tag it came with. */
    public function receivedStep(): ?TagStep
    {
        return $this->steps->firstWhere('step', TagStepType::Received);
    }

    /**
     * Who marked this tag as needing a reprint, and when. Null when it doesn't need one.
     *
     * The mark is on the printed copy, so printing the tag again clears it, and cancelling
     * that printing brings it back.
     */
    public function needsReprintStep(): ?TagStep
    {
        return $this->receivedStep() === null && ! $this->isSubstituted()
            ? $this->steps->first(fn (TagStep $step) => in_array($step->step, TagStepType::reprints(), true)
                && $step->print_run_id === $this->printRuns->first()?->id)
            : null;
    }

    /** Who scanned this printed copy as left over, and when. Null when it wasn't, or when its gift came back after all. */
    public function notTakenStep(PrintRun $copy): ?TagStep
    {
        $steps = $this->steps->where('print_run_id', $copy->id);

        return $steps->contains('step', TagStepType::Received) ? null : $steps->firstWhere('step', TagStepType::NotTaken);
    }

    /** True when the tag is not out anymore, because its newest copy was left over. The gift is still missing. */
    public function isNotTaken(): bool
    {
        $newest = $this->printRuns->first();

        return $newest !== null && $this->receivedStep() === null && $this->notTakenStep($newest) !== null;
    }

    /** Where this copy went after it was left over: the same paper, at its next location. Null when it was disposed of. */
    public function moveOf(PrintRun $copy): ?PrintRun
    {
        return $this->printRuns->last(fn (PrintRun $run) => $run->isMove()
            && $run->id > $copy->id
            && $run->pivot->tag_code === $copy->pivot->tag_code);
    }

    /** Why this leftover copy can't be put out at another location, or null when it can. */
    public function whyNotMovable(PrintRun $copy, Location $to): ?string
    {
        return match (true) {
            ! $copy->is($this->printRuns->first()) => 'It was replaced by a newer tag, so it must not be put out again.',
            $this->receivedStep() !== null => 'Its gift already came back, with another copy of this tag.',
            $this->isSubstituted() => 'Something else is already in the bag for this wish.',
            $this->needsReprintStep() !== null => 'It is waiting to be printed again, with a new barcode.',
            $this->isOutdated() => 'The child\'s details changed after it was printed, so it has to be printed again.',
            $this->printRuns->contains('location_id', $to->id) => "It was at {$to->name} before, and a tag doesn't go back to the same location.",
            default => null,
        };
    }

    /**
     * Put a leftover copy out at another location. It is the same paper with the same barcode. It counts as
     * not taken where it was, and as sent to the new location.
     *
     * @return bool False when it can't be moved, or when someone else already scanned it.
     */
    public function moveCopy(PrintRun $copy, Location $to, User $user): bool
    {
        return DB::transaction(function () use ($copy, $to, $user) {
            // Lock the row, so two people scanning the same tag cannot both move it.
            self::query()->lockForUpdate()->findOrFail($this->id);
            $this->unsetRelation('steps')->unsetRelation('printRuns');

            if ($this->whyNotMovable($copy, $to) !== null || ! $this->addStep(TagStepType::NotTaken, $copy, $user)) {
                return false;
            }

            $this->allPrintRuns()->attach(PrintRun::forMove($copy, $to, $user), [
                'tag_code' => $copy->pivot->tag_code,
                'printed_details' => $copy->pivot->printed_details,
                'accepted_details' => $copy->pivot->accepted_details,
            ]);
            $this->unsetRelation('printRuns')->unsetRelation('allPrintRuns');

            return true;
        });
    }

    /**
     * Take back that a copy was left over. If it was moved, it is back at the location it came from.
     *
     * @return bool False when something happened to the tag since it was moved.
     */
    public function cancelNotTaken(PrintRun $copy): bool
    {
        return DB::transaction(function () use ($copy) {
            self::query()->lockForUpdate()->findOrFail($this->id);
            $this->unsetRelation('steps')->unsetRelation('printRuns');

            $move = $this->moveOf($copy);

            if ($move !== null) {
                if (! $move->is($this->printRuns->first()) || $this->steps->contains('print_run_id', $move->id)) {
                    return false;
                }

                $move->wishes()->detach($this->id);
                $move->deleteEmptyMove();
            }

            $this->steps()->where('print_run_id', $copy->id)->where('step', TagStepType::NotTaken)->update(['cancelled_at' => now()]);
            $this->unsetRelation('steps')->unsetRelation('printRuns')->unsetRelation('allPrintRuns');

            return true;
        });
    }

    /**
     * Save a step for the copy of this tag that was scanned.
     *
     * @return bool False when nothing was saved, because the gift is already received or the copy already has this step.
     *              A copy can still be left over when its gift came back with another copy.
     */
    public function addStep(TagStepType $type, PrintRun $copy, User $user): bool
    {
        return DB::transaction(function () use ($type, $copy, $user) {
            // Lock the row, so two people scanning the same tag cannot both count it.
            self::query()->lockForUpdate()->findOrFail($this->id);
            $this->unsetRelation('steps');

            $received = $this->receivedStep();
            $isDone = $received !== null && ($type !== TagStepType::NotTaken || $received->print_run_id === $copy->id);

            if ($isDone || $this->steps->where('print_run_id', $copy->id)->contains('step', $type)) {
                return false;
            }

            $this->steps()->create(['print_run_id' => $copy->id, 'step' => $type, 'user_id' => $user->id]);
            $this->unsetRelation('steps');

            return true;
        });
    }

    /**
     * Ask for a reprint of a tag that is still out. Unlike a scan, this doesn't say that the tag came back.
     *
     * @return bool False when nothing was saved, because the tag is no longer out.
     */
    public function requestReprint(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            // Lock the row, so a gift that is being received right now is not marked too.
            self::query()->lockForUpdate()->findOrFail($this->id);
            $wish = self::query()->notReturned()->find($this->id);

            return $wish !== null && $wish->addStep(TagStepType::ReprintRequested, $wish->printRuns->first(), $user);
        });
    }

    /** Take back a gift that was marked received by mistake. The step stays in the database. */
    public function cancelReceived(): void
    {
        $this->steps()->where('step', TagStepType::Received)->update(['cancelled_at' => now()]);
        $this->unsetRelation('steps');
    }

    /**
     * Tags whose gift came back complete, with any copy of the tag.
     *
     * @param  Builder<self>  $query
     */
    public function scopeReceived(Builder $query): void
    {
        $query->whereHas('steps', fn (Builder $query) => $query->where('step', TagStepType::Received));
    }

    /**
     * Tags whose newest copy was marked as needing a reprint, and that are not received or substituted since.
     *
     * @param  Builder<self>  $query
     * @param  TagStepType|null  $type  Only tags marked in this way. Null for any.
     */
    public function scopeNeedsReprint(Builder $query, ?TagStepType $type = null): void
    {
        $query
            ->notSubstituted()
            ->whereNot(fn (Builder $query) => $query->received())
            ->whereHas('steps', fn (Builder $query) => $query
                ->whereIn('step', $type ? [$type] : TagStepType::reprints())
                ->where('print_run_id', '=', TagStep::newestPrinting()));
    }

    /**
     * Who confirmed that something else is in the bag for this wish.
     *
     * @return BelongsTo<User, $this>
     */
    public function substitutedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'substituted_by');
    }

    /** True when the tag did not come back and something else was put in the bag, see Household::markBagReady(). */
    public function isSubstituted(): bool
    {
        return $this->substituted_at !== null;
    }

    /** @param  Builder<self>  $query */
    public function scopeSubstituted(Builder $query): void
    {
        $query->whereNotNull('substituted_at');
    }

    /** @param  Builder<self>  $query */
    public function scopeNotSubstituted(Builder $query): void
    {
        $query->whereNull('substituted_at');
    }

    /**
     * Only finished registrations have tags.
     *
     * @param  Builder<self>  $query
     */
    public function scopeReadyForTags(Builder $query): void
    {
        $query->whereHas('child.household', fn (Builder $query) => $query->whereNotNull('completed_at'));
    }

    /** @param  Builder<self>  $query */
    public function scopeForYear(Builder $query, ProgramYear $year): void
    {
        $query->whereHas('child', fn (Builder $query) => $query->where('program_year_id', $year->id));
    }

    /**
     * Tags that were printed and have to be printed again: marked for it, or changed after printing.
     *
     * @param  Builder<self>  $query
     */
    public function scopeToReprint(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->needsReprint())
            ->orWhere(fn (Builder $query) => $query->outdated()));
    }

    /**
     * This year's tags that say something else than the child's record, see changesSincePrinted().
     *
     * @param  Builder<self>  $query
     */
    public function scopeOutdated(Builder $query): void
    {
        // The database finds the few records saved since they were printed, and the details decide.
        $changed = self::query()
            ->with(['child.household.programYear', 'printRuns', 'steps'])
            ->readyForTags()
            ->whereRelation('child.household.programYear', 'is_current', true)
            ->notSubstituted()
            ->whereNot(fn (Builder $query) => $query->received())
            ->whereHas('printRuns', fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->whereColumn('wishes.updated_at', '>=', 'print_runs.created_at')
                    ->orWhereExists(Child::query()
                        ->whereColumn('children.id', 'wishes.child_id')
                        ->whereColumn('children.updated_at', '>=', 'print_runs.created_at'))))
            ->get()
            ->filter(fn (self $wish) => $wish->isOutdated());

        $query->whereKey($changed->modelKeys());
    }

    /**
     * Tags whose newest print went to this location.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAtLocation(Builder $query, Location|int $location): void
    {
        $query->where(
            self::newestPrinting('location_id'),
            '=',
            $location instanceof Location ? $location->id : $location,
        );
    }

    /**
     * Tags that are still out: printed, and neither received, waiting for a reprint, substituted, nor left over.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNotReturned(Builder $query): void
    {
        $query
            ->whereHas('printRuns')
            ->notSubstituted()
            ->whereNot(fn (Builder $query) => $query->received())
            ->whereNot(fn (Builder $query) => $query->needsReprint())
            ->whereNot(fn (Builder $query) => $query->notTaken());
    }

    /**
     * Tags whose newest copy was left over at its location, and whose gift did not come back. See isNotTaken().
     *
     * @param  Builder<self>  $query
     */
    public function scopeNotTaken(Builder $query): void
    {
        $query
            ->whereNot(fn (Builder $query) => $query->received())
            ->whereHas('steps', fn (Builder $query) => $query
                ->where('step', TagStepType::NotTaken)
                ->where('print_run_id', '=', TagStep::newestPrinting()));
    }

    /**
     * By the number people see: the year, the household, then the child.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByFullNumber(Builder $query, string $direction = 'asc'): void
    {
        $child = Child::query()
            ->join('households', 'households.id', '=', 'children.household_id')
            ->join('program_years', 'program_years.id', '=', 'households.program_year_id')
            ->whereColumn('children.id', 'wishes.child_id');

        foreach (['program_years.year', 'households.number', 'children.number'] as $part) {
            $query->orderBy($child->clone()->select($part), $direction);
        }
    }

    /**
     * The database's version of the child's age, see ProgramYear::ageOf().
     *
     * With dates written as numbers, such as 20271225 - 20190704 = 80521, everything before the last 4 digits is the age.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByAge(Builder $query, string $direction = 'asc'): void
    {
        $today = (int) today()->format('Ymd');
        $christmas = 'program_years.year * 10000 + 1225';
        $birthday = "cast(replace(substr(cast(children.birthday as varchar(10)), 1, 10), '-', '') as integer)";

        $query->orderBy(
            Child::query()
                ->join('program_years', 'program_years.id', '=', 'children.program_year_id')
                ->whereColumn('children.id', 'wishes.child_id')
                ->selectRaw("((case when {$christmas} < {$today} then {$christmas} else {$today} end) - {$birthday}) / 10000"),
            $direction,
        );
    }

    /**
     * By the words in the Status column of the Tags page: the kinds of reprints, then not taken, then returned, then tags without a status.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByStatus(Builder $query, string $direction = 'asc'): void
    {
        // The first one that fits a tag counts. The numbers are the order of the words.
        $statuses = [
            [5, self::query()->received()],
            [2, self::query()->needsReprint(TagStepType::NeedsReprint)],
            [3, self::query()->needsReprint()],
            [1, self::query()->outdated()],
            [4, self::query()->notTaken()],
        ];

        $cases = '';
        $bindings = [];

        foreach ($statuses as [$place, $wishes]) {
            $wishes->select('wishes.id');
            $cases .= " when wishes.id in ({$wishes->toSql()}) then {$place}";
            $bindings = [...$bindings, ...$wishes->getBindings()];
        }

        $query->orderByRaw("case{$cases} else 6 end ".($direction === 'desc' ? 'desc' : 'asc'), $bindings);
    }

    /**
     * One column of a tag's newest printing that is not cancelled, to use inside a query for wishes.
     *
     * @return Builder<PrintRun>
     */
    public static function newestPrinting(string $column): Builder
    {
        return PrintRun::query()
            ->select("print_runs.{$column}")
            ->join('print_run_wish', 'print_run_wish.print_run_id', '=', 'print_runs.id')
            ->whereColumn('print_run_wish.wish_id', 'wishes.id')
            ->whereNull('cancelled_at')
            ->latest('print_runs.id')
            ->limit(1);
    }

    /**
     * Tags that donors can still find at this location: sent there, and not back in any way.
     *
     * @param  Builder<self>  $query
     */
    public function scopeStillOutAt(Builder $query, Location $location): void
    {
        $query
            ->atLocation($location)
            ->whereNot(fn (Builder $query) => $query->received())
            ->whereNot(fn (Builder $query) => $query->needsReprint())
            ->whereNot(fn (Builder $query) => $query->notTaken());
    }

    /**
     * Tags waiting to be printed: not printed yet, marked as needing a reprint, or changed after
     * printing, and nothing else was put in the bag.
     *
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query
            ->notSubstituted()
            // A gift can come back with a tag whose printing was cancelled.
            ->whereNot(fn (Builder $query) => $query->received())
            ->where(fn (Builder $query) => $query
                ->whereDoesntHave('printRuns')
                ->orWhere(fn (Builder $query) => $query->toReprint()));
    }

    /**
     * Of these tags, the ones that were already at this location the last time they were
     * printed. A reprint goes somewhere else.
     *
     * @param  Collection<int, self>  $wishes
     * @return Collection<int, self>
     */
    public static function lastSentTo(Location $location, Collection $wishes): Collection
    {
        return self::query()
            ->with('child.household.programYear')
            ->atLocation($location)
            ->whereKey($wishes->modelKeys())
            ->orderBy('id')
            ->get();
    }

    /**
     * Pending tags that can go to this location: not back to where they were, and
     * without putting two tags of one child there. Reprints come first, then every child's first wish before any second one.
     *
     * @return Collection<int, self>
     */
    public static function pendingTagsFor(ProgramYear $year, Location $location): Collection
    {
        return self::query()
            ->with(['child', 'steps', 'printRuns'])
            ->readyForTags()
            ->forYear($year)
            ->pending()
            // Not back to where it was, see lastSentTo().
            ->whereNotIn('wishes.id', self::query()->atLocation($location)->select('wishes.id'))
            // Not where the child's other tag is.
            ->whereNotExists(self::query()
                ->from('wishes', 'other_wishes')
                ->whereColumn('other_wishes.child_id', 'wishes.child_id')
                ->whereColumn('other_wishes.id', '!=', 'wishes.id')
                ->whereIn('other_wishes.id', self::query()->stillOutAt($location)->select('wishes.id')))
            ->get()
            ->sortBy(fn (self $wish) => [$wish->printRuns->isEmpty(), $wish->position, $wish->child->number])
            ->unique('child_id')
            ->values();
    }

    /**
     * The children who would have two tags at the location if these tags went there.
     *
     * @param  Collection<int, self>  $wishes
     * @return Collection<int, Child>
     */
    public static function childrenWithBothTagsAt(Location $location, Collection $wishes): Collection
    {
        $alreadyThere = self::query()
            ->stillOutAt($location)
            ->whereIn('child_id', $wishes->pluck('child_id'))
            ->whereKeyNot($wishes->modelKeys())
            ->pluck('child_id');

        $twice = $wishes->pluck('child_id')->merge($alreadyThere)->duplicates()->unique();

        return Child::query()->with('household.programYear')->whereKey($twice)->orderBy('number')->get();
    }

    /**
     * Find tags by household or child number, by wish, or by the code under the barcode.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereLike('description', "%{$search}%")
            ->orWhere(fn (Builder $query) => $query->whereCode($search))
            ->orWhereHas('child', fn (Builder $query) => $query->whereFullNumber($search)));
    }

    /**
     * The tag that was printed with this code. Any code it ever had counts, so a replaced tag is still recognized.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWhereCode(Builder $query, string $code): void
    {
        $query->whereHas('allPrintRuns', fn (Builder $query) => $query
            ->where('print_run_wish.tag_code', Barcode::plain($code)));
    }
}
