<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\NoteType;
use Database\Factories\ChildFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A child in one year's registration. Numbered in order across all households of the year. */
#[Fillable(['first_name', 'last_name', 'birthday', 'gender', 'shirt_size', 'pants_size', 'shoe_size'])]
class Child extends Model
{
    /** @use HasFactory<ChildFactory> */
    use HasFactory;

    /** Each wish becomes one tag. */
    public const WISHES = 2;

    /** Keeps a wish short enough to read at a glance on a tag. */
    public const WORDS_PER_WISH = 3;

    protected static function booted(): void
    {
        static::creating(function (self $child) {
            $child->program_year_id = $child->household->program_year_id;
            $child->number ??= $child->household->programYear->takeNextNumber('last_child_number');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'gender' => Gender::class,
        ];
    }

    /** @return BelongsTo<Household, $this> */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /** @return HasMany<Wish, $this> */
    public function wishes(): HasMany
    {
        return $this->hasMany(Wish::class)->orderBy('position');
    }

    /** Once a tag was printed for a child, the record has to stay to explain it. */
    public function hasPrintedTags(): bool
    {
        return $this->wishes()->has('allPrintRuns')->exists();
    }

    /** @return HasMany<Note, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(Note::class)->orderBy('id');
    }

    /** @return HasOne<Note, $this> */
    public function registrationNote(): HasOne
    {
        return $this->hasOne(Note::class)->withAttributes(['type' => NoteType::Registration]);
    }

    protected function name(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->first_name} {$this->last_name}"));
    }

    /** In whole years, 0 for a baby under one. Null until the birthday is known. */
    protected function age(): Attribute
    {
        return Attribute::get(fn () => $this->birthday === null ? null : $this->household->programYear->ageOf($this->birthday));
    }

    /** The number people see, such as 27001-0001: the year and household, then the child. */
    protected function fullNumber(): Attribute
    {
        return Attribute::get(fn () => sprintf('%s-%04d', $this->household->full_number, $this->number));
    }

    /**
     * Match a number as people write it: 27001-0001 for one child, or 27001 for all of a household's children.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWhereFullNumber(Builder $query, string $number): void
    {
        $query
            ->whereHas('household', fn (Builder $query) => $query->whereFullNumber($number))
            // Digits only: a tag code can end in something like 5E9, which PHP reads as five billion.
            ->when(preg_match('/-(\d{1,6})$/', trim($number), $parts), fn (Builder $query) => $query->where('number', (int) $parts[1]));
    }
}
