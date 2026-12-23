<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\TagStepType;
use App\Support\Barcode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
     * Empty when nothing is, when staff said the difference doesn't matter, and
     * for tags printed before the details were saved.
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
     * Why the tag is on the "Tags needing reprint" list.
     *
     * @return array<string>
     */
    public function reprintReasons(): array
    {
        $step = $this->needsReprintStep();
        $marked = $step === null ? [] : ["Marked \"needs reprinted\" by {$step->user->name} on {$step->created_at->format('M j')}"];

        return [...$marked, ...$this->changesSincePrinted()];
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
            'Age' => $birthday === null ? null : $this->child->family->programYear->ageOf(Carbon::parse($birthday), $printedAt),
        ]);
    }

    /**
     * Leave the printed tag as it is, although the child's details changed. A
     * later change puts the tag back on the list.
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
        return $this->receivedStep() === null
            ? $this->steps->first(fn (TagStep $step) => $step->step === TagStepType::NeedsReprint
                && $step->print_run_id === $this->printRuns->first()?->id)
            : null;
    }

    /**
     * Save a step for the copy of this tag that was scanned.
     *
     * @return bool False when nothing was saved, because the gift is already received or the copy already has this step.
     */
    public function addStep(TagStepType $type, PrintRun $copy, User $user): bool
    {
        return DB::transaction(function () use ($type, $copy, $user) {
            // Lock the row, so two people scanning the same tag cannot both count it.
            self::query()->lockForUpdate()->findOrFail($this->id);
            $this->unsetRelation('steps');

            if ($this->receivedStep() !== null || $this->steps->where('print_run_id', $copy->id)->contains('step', $type)) {
                return false;
            }

            $this->steps()->create(['print_run_id' => $copy->id, 'step' => $type, 'user_id' => $user->id]);
            $this->unsetRelation('steps');

            return true;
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
     * Tags whose newest copy was marked as needing a reprint, and that are not received since.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNeedsReprint(Builder $query): void
    {
        $query
            ->whereNot(fn (Builder $query) => $query->received())
            ->whereHas('steps', fn (Builder $query) => $query
                ->where('step', TagStepType::NeedsReprint)
                ->where('print_run_id', '=', PrintRun::query()
                    ->select('print_runs.id')
                    ->join('print_run_wish', 'print_run_wish.print_run_id', '=', 'print_runs.id')
                    ->whereColumn('print_run_wish.wish_id', 'tag_steps.wish_id')
                    ->whereNull('print_runs.cancelled_at')
                    ->latest('print_runs.id')
                    ->limit(1)));
    }

    /**
     * Only finished registrations have tags.
     *
     * @param  Builder<self>  $query
     */
    public function scopeReadyForTags(Builder $query): void
    {
        $query->whereHas('child.family', fn (Builder $query) => $query->whereNotNull('completed_at'));
    }

    /** @param  Builder<self>  $query */
    public function scopeForYear(Builder $query, ProgramYear $year): void
    {
        $query->whereHas('child', fn (Builder $query) => $query->where('program_year_id', $year->id));
    }

    /**
     * Tags on the "Tags needing reprint" list: marked in "Receive donations", or changed after printing.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOnReprintList(Builder $query, ProgramYear $year): void
    {
        // A gift that already came back doesn't need its tag any more.
        $query
            ->readyForTags()
            ->forYear($year)
            ->whereNot(fn (Builder $query) => $query->received())
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->needsReprint())
                ->orWhere(fn (Builder $query) => $query->outdated($year)));
    }

    /**
     * Tags that say something else than the child's record, see changesSincePrinted().
     *
     * @param  Builder<self>  $query
     */
    public function scopeOutdated(Builder $query, ProgramYear $year): void
    {
        // The database finds the few records saved since they were printed, and the details decide.
        $changed = self::query()
            ->with(['child.family.programYear', 'printRuns'])
            ->readyForTags()
            ->forYear($year)
            ->whereHas('printRuns', fn (Builder $query) => $query
                ->whereNotNull('print_run_wish.printed_details')
                ->where(fn (Builder $query) => $query
                    ->whereColumn('wishes.updated_at', '>=', 'print_runs.created_at')
                    ->orWhereExists(Child::query()
                        ->whereColumn('children.id', 'wishes.child_id')
                        ->whereColumn('children.updated_at', '>=', 'print_runs.created_at'))))
            ->get()
            ->filter(fn (self $wish) => $wish->changesSincePrinted() !== []);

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
            PrintRun::query()
                ->select('location_id')
                ->join('print_run_wish', 'print_run_wish.print_run_id', '=', 'print_runs.id')
                ->whereColumn('print_run_wish.wish_id', 'wishes.id')
                ->whereNull('cancelled_at')
                ->latest('print_runs.id')
                ->limit(1),
            '=',
            $location instanceof Location ? $location->id : $location,
        );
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
            ->whereNot(fn (Builder $query) => $query->needsReprint());
    }

    /**
     * Tags waiting to be printed: not printed yet, or marked as needing a reprint.
     *
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query
            // A gift can come back with a tag whose printing was cancelled.
            ->whereNot(fn (Builder $query) => $query->received())
            ->where(fn (Builder $query) => $query
                ->whereDoesntHave('printRuns')
                ->orWhere(fn (Builder $query) => $query->needsReprint()));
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
            ->with('child.family.programYear')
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
            ->sortBy(fn (self $wish) => [$wish->needsReprintStep() === null, $wish->position, $wish->child->number])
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

        return Child::query()->with('family.programYear')->whereKey($twice)->orderBy('number')->get();
    }

    /**
     * Find tags by family or child number, by wish, or by the code under the barcode.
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
