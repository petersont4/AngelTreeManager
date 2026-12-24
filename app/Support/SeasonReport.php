<?php

namespace App\Support;

use App\Enums\TagStepType;
use App\Models\Child;
use App\Models\Household;
use App\Models\Location;
use App\Models\ProgramYear;
use App\Models\Wish;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The numbers of one program year, for the season report.
 *
 * tags() counts every wish once, however often its tag was printed. The locations count printed
 * copies, because each copy hung in one place, and leftover tags that moved count at both places. So the locations can add up to more than tags().
 */
class SeasonReport
{
    /** @var Collection<int, int>|null */
    private ?Collection $finishedLocations = null;

    public function __construct(private readonly ProgramYear $year) {}

    /**
     * Finished registrations, and the ones that got their bag.
     *
     * @return array{registered: int, served: int}
     */
    public function households(): array
    {
        return [
            'registered' => $this->registered()->count(),
            'served' => $this->registered()->whereNotNull('picked_up_at')->count(),
        ];
    }

    /** @return array{registered: int, served: int} */
    public function children(): array
    {
        return [
            'registered' => Child::query()->whereIn('household_id', $this->registered()->select('id'))->count(),
            'served' => Child::query()->whereIn('household_id', $this->registered()->whereNotNull('picked_up_at')->select('id'))->count(),
        ];
    }

    /** The tags that were printed. The newest copy says whether an unreturned one was taken. */
    public function tags(): TagResults
    {
        $notTaken = $this->unreturned()->whereHas('steps', $this->isNewestCopyNotTaken(...))->count();

        [$finished, $open] = $this->unreturned()
            ->whereDoesntHave('steps', $this->isNewestCopyNotTaken(...))
            ->select(['location_id' => Wish::newestPrinting('location_id')])
            ->toBase()
            ->pluck('location_id')
            ->partition(fn (int $location) => $this->finishedLocations()->contains($location));

        return new TagResults(
            returned: Wish::query()->forYear($this->year)->received()->count(),
            neverReturned: $finished->count(),
            notTaken: $notTaken,
            unknown: $open->count(),
        );
    }

    /** Unreturned tags whose wish got something else in the bag. */
    public function substituted(): int
    {
        return $this->unreturned()->substituted()->count();
    }

    /**
     * The copies sent to each location, by its name.
     *
     * @return Collection<string, TagResults>
     */
    public function locations(): Collection
    {
        return $this->byLocationName(TagCounts::giftTags($this->year));
    }

    /**
     * The same for Forgotten Angel tags. They are for no child, so tags() and locations() leave them out.
     *
     * @return Collection<string, TagResults>
     */
    public function forgottenAngels(): Collection
    {
        return $this->byLocationName(TagCounts::forgottenAngelTags($this->year));
    }

    /**
     * @param  Collection<int, TagCounts>  $counts  By location id.
     * @return Collection<string, TagResults>
     */
    private function byLocationName(Collection $counts): Collection
    {
        return Location::query()
            ->whereKey($counts->keys())
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Location $location) => [
                $location->name => TagResults::forLocation($counts[$location->id], $this->finishedLocations()->contains($location->id)),
            ]);
    }

    /** @return Builder<Household> */
    private function registered(): Builder
    {
        return Household::query()->whereBelongsTo($this->year)->whereNotNull('completed_at');
    }

    /** @return Builder<Wish> */
    private function unreturned(): Builder
    {
        return Wish::query()
            ->forYear($this->year)
            ->whereHas('printRuns')
            ->whereNot(fn (Builder $query) => $query->received());
    }

    private function isNewestCopyNotTaken(Builder $query): void
    {
        $query
            ->where('step', TagStepType::NotTaken)
            ->where('print_run_id', '=', Wish::newestPrinting('id'));
    }

    /** @return Collection<int, int> */
    private function finishedLocations(): Collection
    {
        return $this->finishedLocations ??= $this->year->locations()
            ->wherePivotNotNull('finished_at')
            ->pluck('locations.id');
    }
}
