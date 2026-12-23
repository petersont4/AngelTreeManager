<?php

namespace App\Models;

use App\Support\Barcode;
use Database\Factories\ForgottenAngelTagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    /** @param  Builder<self>  $query */
    public function scopeWhereCode(Builder $query, string $code): void
    {
        $query->where('tag_code', Barcode::plain($code));
    }

    public static function findByCode(string $code): ?self
    {
        return self::query()->whereCode($code)->first();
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

    /** Take back a gift that was marked received by mistake. */
    public function cancelReceived(): void
    {
        $this->forceFill(['received_at' => null, 'received_by' => null])->save();
    }
}
