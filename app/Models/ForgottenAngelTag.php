<?php

namespace App\Models;

use App\Support\Barcode;
use Database\Factories\ForgottenAngelTagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * One copy of a Forgotten Angel tag on paper. Its code starts with FA.
 *
 * When the gift comes back, only that is recorded. The gift goes on a table to be used later.
 */
#[Fillable(['tag_code'])]
class ForgottenAngelTag extends Model
{
    /** @use HasFactory<ForgottenAngelTagFactory> */
    use HasFactory;

    public const CODE_PREFIX = 'FA';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
            'not_taken_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ForgottenAngel, $this> */
    public function forgottenAngel(): BelongsTo
    {
        return $this->belongsTo(ForgottenAngel::class);
    }

    /** @return BelongsTo<User, $this> */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return BelongsTo<User, $this> */
    public function notTakenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'not_taken_by');
    }

    /**
     * Not back with a gift, and not scanned as left over.
     *
     * @param  Builder<self>  $query
     */
    public function scopeStillOut(Builder $query): void
    {
        $query->whereNull('received_at')->whereNull('not_taken_at');
    }

    /** @param  Builder<self>  $query */
    public function scopeWhereCode(Builder $query, string $code): void
    {
        $query->where('tag_code', Barcode::plain($code));
    }

    /** Where the tag is now. One that moved has an earlier record with the same code for each location before. */
    public static function findByCode(string $code): ?self
    {
        return self::query()->whereCode($code)->latest('id')->first();
    }

    /**
     * Record that the gift came back.
     *
     * @return bool False when it was received already, such as by someone else a moment ago.
     */
    public function receive(User $user): bool
    {
        // The database checks and saves in one step, so two people cannot both receive it.
        $saved = self::query()
            ->whereKey($this->getKey())
            ->whereNull('received_at')
            ->update(['received_at' => now(), 'received_by' => $user->id]);

        $this->refresh();

        return $saved === 1;
    }

    /**
     * Record that no donor took this copy. When a gift comes in with it after that, it was taken after all.
     *
     * @return bool False when it is no longer out.
     */
    public function markNotTaken(User $user): bool
    {
        $saved = self::query()
            ->whereKey($this->getKey())
            ->stillOut()
            ->update(['not_taken_at' => now(), 'not_taken_by' => $user->id]);

        $this->refresh();

        return $saved === 1;
    }

    /** Why this leftover copy can't be put out at another location, or null when it can. */
    public function whyNotMovable(Location $to): ?string
    {
        $wasThere = self::query()
            ->whereCode($this->tag_code)
            ->whereRelation('forgottenAngel.printRun', 'location_id', $to->id)
            ->exists();

        return $wasThere ? "It was at {$to->name} before, and a tag doesn't go back to the same location." : null;
    }

    /**
     * Put a leftover copy out at another location, see Wish::moveCopy().
     *
     * @return bool False when it can't be moved, or when it is no longer out.
     */
    public function move(Location $to, User $user): bool
    {
        return DB::transaction(function () use ($to, $user) {
            if ($this->whyNotMovable($to) !== null || ! $this->markNotTaken($user)) {
                return false;
            }

            PrintRun::forMove($this->forgottenAngel->printRun, $to, $user, $this->forgottenAngel)
                ->forgottenAngel->tags()->create(['tag_code' => $this->tag_code]);

            return true;
        });
    }

    /**
     * Take back that this copy was left over. If it was moved, it is back at the location it came from.
     *
     * @return bool False when something happened to the tag since it was moved.
     */
    public function cancelNotTaken(): bool
    {
        return DB::transaction(function () {
            $moved = self::query()->whereCode($this->tag_code)->where('id', '>', $this->id)->oldest('id')->first();

            if ($moved !== null) {
                if (self::query()->whereKey($moved->id)->stillOut()->delete() === 0) {
                    return false;
                }

                $moved->forgottenAngel->printRun->deleteEmptyMove();
            }

            return $this->forceFill(['not_taken_at' => null, 'not_taken_by' => null])->save();
        });
    }

    /** Take back a gift that was marked received by mistake. */
    public function cancelReceived(): void
    {
        $this->forceFill(['received_at' => null, 'received_by' => null])->save();
    }
}
