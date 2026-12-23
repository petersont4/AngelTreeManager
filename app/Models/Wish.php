<?php

namespace App\Models;

use App\Enums\Gender;
use App\Support\Barcode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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
        return $this->changesSincePrinted();
    }

    public function needsReprint(): bool
    {
        return false;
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
     * Tags on the "Tags needing reprint" list.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNeedingReprint(Builder $query, ProgramYear $year): void
    {
        $query->outdated($year);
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
     * Tags never printed that can go to this location without putting two tags
     * of one child there. Every child's first wish comes before any second one.
     *
     * @return Collection<int, self>
     */
    public static function newTagsFor(ProgramYear $year, Location $location): Collection
    {
        return self::query()
            ->with('child')
            ->readyForTags()
            ->forYear($year)
            ->whereDoesntHave('printRuns')
            ->whereNotIn('child_id', self::query()->atLocation($location)->select('child_id'))
            ->get()
            ->sortBy(fn (self $wish) => [$wish->position, $wish->child->number])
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
            ->atLocation($location)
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
            // Any code the tag ever had, so a replaced tag is still recognized.
            ->orWhereHas('allPrintRuns', fn (Builder $query) => $query
                ->where('print_run_wish.tag_code', Barcode::plain($search)))
            ->orWhereHas('child', fn (Builder $query) => $query
                ->whereHas('family', fn (Builder $query) => $query->whereFullNumber($search))
                ->when(str_contains($search, '-'), fn (Builder $query) => $query
                    ->where('number', (int) Str::after($search, '-')))));
    }
}
