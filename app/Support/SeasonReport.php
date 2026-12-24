<?php

namespace App\Support;

use App\Enums\TagStepType;
use App\Models\Child;
use App\Models\Household;
use App\Models\Location;
use App\Models\ProgramYear;
use App\Models\Wish;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The numbers of one program year, for the season report.
 *
 * tags() counts every wish once, however often its tag was printed. The locations count printed
 * copies, because each copy hung in one place. So the locations can add up to more than tags().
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
    public function tags(): TagCounts
    {
        $notTaken = $this->unreturned()->whereHas('steps', $this->isNewestCopyNotTaken(...))->count();

        [$finished, $open] = $this->unreturned()
            ->whereDoesntHave('steps', $this->isNewestCopyNotTaken(...))
            ->select(['location_id' => Wish::newestPrinting('location_id')])
            ->toBase()
            ->pluck('location_id')
            ->partition(fn (int $location) => $this->finishedLocations()->contains($location));

        return new TagCounts(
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
     * @return Collection<string, TagCounts>
     */
    public function locations(): Collection
    {
        $step = fn (string $alias, TagStepType $type) => fn (JoinClause $join) => $join
            ->on("{$alias}.wish_id", 'print_run_wish.wish_id')
            ->on("{$alias}.print_run_id", 'print_run_wish.print_run_id')
            ->where("{$alias}.step", $type->value)
            ->whereNull("{$alias}.cancelled_at");

        return $this->countByLocation(DB::table('print_run_wish')
            ->join('print_runs', 'print_runs.id', '=', 'print_run_wish.print_run_id')
            ->leftJoin('tag_steps as received', $step('received', TagStepType::Received))
            ->leftJoin('tag_steps as not_taken', $step('not_taken', TagStepType::NotTaken))
            // A cancelled printing was never put out, except when a gift came back with it.
            ->where(fn ($query) => $query->whereNull('print_runs.cancelled_at')->orWhereNotNull('received.id'))
            ->selectRaw('count(received.id) as returned')
            ->selectRaw('sum(case when received.id is null and not_taken.id is not null then 1 else 0 end) as not_taken'));
    }

    /**
     * The same for Forgotten Angel tags. They are for no child, so tags() and locations() leave them out.
     *
     * @return Collection<string, TagCounts>
     */
    public function forgottenAngels(): Collection
    {
        return $this->countByLocation(DB::table('forgotten_angel_tags')
            ->join('forgotten_angels', 'forgotten_angels.id', '=', 'forgotten_angel_tags.forgotten_angel_id')
            ->join('print_runs', 'print_runs.id', '=', 'forgotten_angels.print_run_id')
            ->where(fn ($query) => $query->whereNull('print_runs.cancelled_at')->orWhereNotNull('received_at'))
            ->selectRaw('count(received_at) as returned')
            ->selectRaw('sum(case when received_at is null and not_taken_at is not null then 1 else 0 end) as not_taken'));
    }

    /** @return Collection<string, TagCounts> */
    private function countByLocation(\Illuminate\Database\Query\Builder $copies): Collection
    {
        $counts = $copies
            ->where('print_runs.program_year_id', $this->year->id)
            ->groupBy('print_runs.location_id')
            ->selectRaw('print_runs.location_id, count(*) as sent')
            ->get()
            ->keyBy('location_id');

        return Location::query()
            ->whereKey($counts->keys())
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Location $location) => [$location->name => TagCounts::forLocation(
                sent: (int) $counts[$location->id]->sent,
                returned: (int) $counts[$location->id]->returned,
                notTaken: (int) $counts[$location->id]->not_taken,
                isFinished: $this->finishedLocations()->contains($location->id),
            )]);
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
