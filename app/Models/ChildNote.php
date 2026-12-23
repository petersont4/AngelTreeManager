<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something staff want to remember about a child. Remembers who wrote it, and when. */
#[Fillable(['body'])]
class ChildNote extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $note) {
            $note->user_id ??= auth()->id();
        });
    }

    /** @return BelongsTo<Child, $this> */
    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
