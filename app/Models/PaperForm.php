<?php

namespace App\Models;

use App\Support\Barcode;
use Database\Factories\PaperFormFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * An appointment card: a blank form printed ahead for a household to take home. Its barcode is
 * linked to the household at the interview, and finds the household again on pickup day.
 */
class PaperForm extends Model
{
    /** @use HasFactory<PaperFormFactory> */
    use HasFactory;

    /**
     * Create the forms for one printing, each with its own code.
     *
     * @return string the batch to print
     */
    public static function createBatch(int $count): string
    {
        $batch = (string) Str::ulid();

        DB::transaction(fn () => Collection::times($count, fn () => (new self)->forceFill([
            'code' => Barcode::newCode('APMT'),
            'batch' => $batch,
            'user_id' => auth()->id(),
        ])->save()));

        return $batch;
    }

    public static function findByCode(string $code): ?self
    {
        return self::query()->firstWhere('code', Barcode::plain($code));
    }

    /**
     * Give this form to a household, next to any others it has.
     *
     * @return bool False when it already belongs to another household.
     */
    public function giveTo(Household $household): bool
    {
        return DB::transaction(function () use ($household) {
            // Lock the row, so the same form cannot go to two households at once.
            $form = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($form->household_id !== null && $form->household_id !== $household->id) {
                return false;
            }

            return $form->forceFill(['household_id' => $household->id])->save();
        });
    }

    /** Take this form away from its household. It can be given out again. */
    public function takeBack(): void
    {
        $this->forceFill(['household_id' => null])->save();
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
