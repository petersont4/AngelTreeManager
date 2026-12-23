<?php

namespace App\Models;

use Database\Factories\GiftCardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The gift card a household got on pickup day, and what it signed. The amount is
 * a copy, so changing the yearly setup later doesn't change what was given.
 */
#[Fillable(['amount', 'last_four', 'signature', 'given_by'])]
class GiftCard extends Model
{
    /** @use HasFactory<GiftCardFactory> */
    use HasFactory;

    private const SIGNATURE_START = 'data:image/png;base64,';

    /** More than enough for a line drawing, and small enough to keep in the database. */
    private const MAX_SIGNATURE_LENGTH = 300_000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'float',
        ];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return BelongsTo<User, $this> */
    public function givenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }

    /** Whether this is a picture from the signature box. The browser sends it, so it could be anything. */
    public static function isSignature(?string $signature): bool
    {
        if ($signature === null
            || strlen($signature) > self::MAX_SIGNATURE_LENGTH
            || ! str_starts_with($signature, self::SIGNATURE_START)) {
            return false;
        }

        $picture = base64_decode(substr($signature, strlen(self::SIGNATURE_START)), strict: true);

        return $picture !== false && (@getimagesizefromstring($picture)['mime'] ?? null) === 'image/png';
    }

    public static function isLastFour(?string $digits): bool
    {
        return preg_match('/\A\d{4}\z/', (string) $digits) === 1;
    }
}
