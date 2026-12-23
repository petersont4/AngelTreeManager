<?php

namespace App\Models;

use App\Enums\TagStepType;
use Database\Factories\TagStepFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that happened to a tag after it was printed: what, who scanned it, and when
 * (created_at). It belongs to the wish, and remembers which printed copy was scanned.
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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
