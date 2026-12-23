<?php

namespace App\Models;

use Database\Factories\GiftCardAmountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The gift card amount for households of one size, and for bigger ones up to the next size on the list. */
#[Fillable(['people', 'amount'])]
class GiftCardAmount extends Model
{
    /** @use HasFactory<GiftCardAmountFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'people' => 'integer',
            'amount' => 'float',
        ];
    }

    /** @return BelongsTo<ProgramYear, $this> */
    public function programYear(): BelongsTo
    {
        return $this->belongsTo(ProgramYear::class);
    }
}
