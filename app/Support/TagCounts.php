<?php

namespace App\Support;

use App\Enums\TagStepType;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\TagStep;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What became of the tags sent to one location. Every printed copy counts, so a tag that was
 * reprinted for a second location counts at both. So does a leftover tag that moved there.
 *
 * Copies of a cancelled printing were never put out, except when a gift came back with one.
 */
readonly class TagCounts
{
    public function __construct(
        public int $sent = 0,
        /** Copies that came back with their gift. */
        public int $returned = 0,
        /** Copies scanned as left over. One that came back with its gift after that was taken after all. */
        public int $notTaken = 0,
    ) {}

    /** Only right once the location is finished. Before that, some of these may still be hanging there. */
    public function taken(): int
    {
        return $this->sent - $this->notTaken;
    }

    /**
     * The gift tags of the children, by location id. A location without any is left out.
     *
     * @return Collection<int, self>
     */
    public static function giftTags(ProgramYear $year): Collection
    {
        $runs = $year->printRuns()->whereNotNull('location_id')->get()->keyBy('id');
        $sent = DB::table('print_run_wish')
            ->whereIn('print_run_id', $runs->reject->isCancelled()->keys())
            ->groupBy('print_run_id')
            ->selectRaw('print_run_id, count(*) as copies')
            ->pluck('copies', 'print_run_id');

        // Read apart from the copies and matched here: joining the two can take the database minutes when they are new.
        $steps = TagStep::query()
            ->whereIn('print_run_id', $runs->keys())
            ->whereIn('step', [TagStepType::Received, TagStepType::NotTaken])
            ->whereNull('cancelled_at')
            ->toBase()
            ->get(['wish_id', 'print_run_id', 'step'])
            ->groupBy('print_run_id');

        return $runs
            ->map(function (PrintRun $run) use ($sent, $steps) {
                [$received, $leftOver] = $steps->get($run->id, collect())
                    ->partition('step', TagStepType::Received->value)
                    ->map->pluck('wish_id');

                return $run->isCancelled()
                    ? new self($received->count(), $received->count())
                    : new self((int) $sent->get($run->id), $received->count(), $leftOver->diff($received)->count());
            })
            ->groupBy(fn (self $counts, int $run) => $runs[$run]->location_id)
            ->map(fn (Collection $counts) => new self($counts->sum('sent'), $counts->sum('returned'), $counts->sum('notTaken')))
            ->filter(fn (self $counts) => $counts->sent > 0)
            ->toBase();
    }

    /**
     * The Forgotten Angel tags, by location id. A location without any is left out.
     *
     * @return Collection<int, self>
     */
    public static function forgottenAngelTags(ProgramYear $year): Collection
    {
        return DB::table('forgotten_angel_tags')
            ->join('forgotten_angels', 'forgotten_angels.id', '=', 'forgotten_angel_tags.forgotten_angel_id')
            ->join('print_runs', 'print_runs.id', '=', 'forgotten_angels.print_run_id')
            ->where('print_runs.program_year_id', $year->id)
            ->where(fn (Builder $query) => $query->whereNull('print_runs.cancelled_at')->orWhereNotNull('received_at'))
            ->groupBy('print_runs.location_id')
            ->selectRaw('print_runs.location_id, count(*) as sent, count(received_at) as returned, count(case when received_at is null then not_taken_at end) as not_taken')
            ->get()
            ->mapWithKeys(fn (object $row) => [$row->location_id => new self((int) $row->sent, (int) $row->returned, (int) $row->not_taken)]);
    }
}
