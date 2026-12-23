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
 * An appointment card: a blank form printed ahead for a family to take home. Its barcode is
 * linked to the family at the interview, and finds the family again on pickup day.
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
     * Give this form to a family, next to any others it has.
     *
     * @return bool False when it already belongs to another family.
     */
    public function giveTo(Family $family): bool
    {
        return DB::transaction(function () use ($family) {
            // Lock the row, so the same form cannot go to two families at once.
            $form = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($form->family_id !== null && $form->family_id !== $family->id) {
                return false;
            }

            return $form->forceFill(['family_id' => $family->id])->save();
        });
    }

    /** Take this form away from its family. It can be given out again. */
    public function takeBack(): void
    {
        $this->forceFill(['family_id' => null])->save();
    }

    /** @return BelongsTo<Family, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
