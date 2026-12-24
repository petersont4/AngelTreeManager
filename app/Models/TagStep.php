<?php

namespace App\Models;

use App\Enums\TagStepType;
use Database\Factories\TagStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that happened to a tag after it was printed: what, who saved it, and when
 * (created_at). It belongs to the wish, and remembers which printed copy it is about.
 *
 * A step that was saved by mistake is cancelled, not deleted.
 */
#[Fillable(['print_run_id', 'step', 'user_id'])]
class TagStep extends Model
{
    /** @use HasFactory<TagStepFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step' => TagStepType::class,
            'cancelled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Wish, $this> */
    public function wish(): BelongsTo
    {
        return $this->belongsTo(Wish::class);
    }

    /** @return BelongsTo<PrintRun, $this> */
    public function printRun(): BelongsTo
    {
        return $this->belongsTo(PrintRun::class);
    }

    /**
     * The printed copies that were left over at a location. One that came back with its gift after that is not.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNotTakenAt(Builder $query, ProgramYear $year, Location $location): void
    {
        $query
            ->where('step', TagStepType::NotTaken)
            ->whereNull('cancelled_at')
            ->whereHas('printRun', fn (Builder $query) => $query
                ->whereNull('cancelled_at')
                ->whereBelongsTo($year)
                ->whereBelongsTo($location))
            ->whereNotExists(self::query()
                ->from('tag_steps', 'received')
                ->whereColumn('received.wish_id', 'tag_steps.wish_id')
                ->whereColumn('received.print_run_id', 'tag_steps.print_run_id')
                ->where('received.step', TagStepType::Received)
                ->whereNull('received.cancelled_at'));
    }

    /**
     * The newest printing of a step's tag that is not cancelled, to use inside a query for steps.
     *
     * @return Builder<PrintRun>
     */
    public static function newestPrinting(): Builder
    {
        return PrintRun::query()
            ->select('print_runs.id')
            ->join('print_run_wish', 'print_run_wish.print_run_id', '=', 'print_runs.id')
            ->whereColumn('print_run_wish.wish_id', 'tag_steps.wish_id')
            ->whereNull('print_runs.cancelled_at')
            ->latest('print_runs.id')
            ->limit(1);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
