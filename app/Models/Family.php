<?php

namespace App\Models;

use App\Enums\NoteType;
use App\Support\Barcode;
use Database\Factories\FamilyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One household's registration for one program year. Everyone in it shares the address. A family that comes back gets
 * a new record, linked to the old one through previous_family_id.
 *
 * number, pickup_at, completed_at and previous_family_id are not fillable on
 * purpose: the number is given out when the record is created, complete() sets
 * the next two, and linkToEarlier() the last.
 */
#[Fillable(['program_year_id', 'guardian_first_name', 'guardian_last_name', 'guardian_relationship', 'guardian_birthday', 'address', 'address_2', 'city', 'state', 'zip', 'phone', 'email', 'id_checked'])]
class Family extends Model
{
    /** @use HasFactory<FamilyFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $family) {
            $family->number ??= $family->programYear->takeNextNumber('last_family_number');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'guardian_birthday' => 'date',
            'id_checked' => 'boolean',
            'pickup_at' => 'datetime',
            'completed_at' => 'datetime',
            'earlier_family_checked' => 'boolean',
        ];
    }

    /** @return BelongsTo<ProgramYear, $this> */
    public function programYear(): BelongsTo
    {
        return $this->belongsTo(ProgramYear::class);
    }

    /** @return BelongsTo<self, $this> */
    public function previousFamily(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_family_id');
    }

    /** @return HasMany<Child, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Child::class)->orderBy('number');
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

    /**
     * The appointment card the family took home, whose barcode is scanned on pickup day.
     *
     * @return HasOne<PaperForm, $this>
     */
    public function paperForm(): HasOne
    {
        return $this->hasOne(PaperForm::class);
    }

    /** @return HasMany<HouseholdMember, $this> */
    public function householdMembers(): HasMany
    {
        return $this->hasMany(HouseholdMember::class)->orderBy('id');
    }

    /**
     * The times this family's bag tag was printed, newest first.
     *
     * @return BelongsToMany<PrintRun, $this>
     */
    public function printRuns(): BelongsToMany
    {
        return $this->allPrintRuns()->whereNull('cancelled_at');
    }

    /** @return BelongsToMany<PrintRun, $this> */
    public function allPrintRuns(): BelongsToMany
    {
        return $this->belongsToMany(PrintRun::class)->withPivot('tag_code')->latest('print_runs.id');
    }

    /**
     * Finished registrations whose bag tag was never printed.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithoutBagTag(Builder $query): void
    {
        $query->whereNotNull('completed_at')->whereDoesntHave('printRuns');
    }

    protected function guardianName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->guardian_first_name} {$this->guardian_last_name}"));
    }

    /** The whole address on one line. */
    protected function fullAddress(): Attribute
    {
        return Attribute::get(fn () => collect([
            $this->address, $this->address_2, $this->city, trim("{$this->state} {$this->zip}"),
        ])->filter()->join(', '));
    }

    /** The number people see, such as 27001: the year, then the family. */
    protected function fullNumber(): Attribute
    {
        return Attribute::get(fn () => sprintf('%02d%03d', $this->programYear->year % 100, $this->number));
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }

    /**
     * Finish the registration and give the family the next open pickup time.
     *
     * @return bool False when every pickup time is taken. The family then stays unfinished.
     */
    public function complete(): bool
    {
        return DB::transaction(function () {
            if (! $this->assignPickupTime()) {
                return false;
            }

            $this->forceFill(['completed_at' => now()])->save();

            return true;
        });
    }

    /** Give the family the next open pickup time, in place of any it had. */
    public function assignPickupTime(): bool
    {
        return DB::transaction(function () {
            // Lock the year, so two families finishing together cannot both take the last place.
            $time = ProgramYear::query()->lockForUpdate()->findOrFail($this->program_year_id)->nextOpenAppointment();

            return $time !== null && $this->forceFill(['pickup_at' => $time])->save();
        });
    }

    /** True when the pickup hours were changed after this family got its time. */
    public function needsNewPickupTime(): bool
    {
        return $this->pickup_at !== null
            && ! $this->programYear->appointmentTimes()->contains(fn (Carbon $time) => $time->equalTo($this->pickup_at));
    }

    /**
     * Records from earlier years that could be this family: the guardian or one
     * of the children has the same first and last name.
     *
     * @return Collection<int, self>
     */
    public function possibleEarlierFamilies(): Collection
    {
        $children = $this->children->filter(fn (Child $child) => filled($child->last_name));

        $matches = self::query()
            ->with(['programYear', 'children'])
            ->whereHas('programYear', fn (Builder $query) => $query->where('year', '<', $this->programYear->year))
            ->where(function (Builder $query) use ($children) {
                $query->where(fn (Builder $query) => $query
                    ->whereRaw('lower(guardian_first_name) = lower(?)', [$this->guardian_first_name])
                    ->whereRaw('lower(guardian_last_name) = lower(?)', [$this->guardian_last_name]));

                foreach ($children as $child) {
                    $query->orWhereHas('children', fn (Builder $query) => $query
                        ->whereRaw('lower(first_name) = lower(?)', [$child->first_name])
                        ->whereRaw('lower(last_name) = lower(?)', [$child->last_name]));
                }
            })
            ->get();

        // A family that came several years in a row is offered once, as its newest record.
        return $matches
            ->whereNotIn('id', $matches->pluck('previous_family_id')->filter())
            ->sortByDesc(fn (self $family) => $family->programYear->year)
            ->values();
    }

    /** Whether staff still have to say if one of the earlier records is this family. */
    public function needsEarlierFamilyCheck(): bool
    {
        return ! $this->earlier_family_checked && $this->possibleEarlierFamilies()->isNotEmpty();
    }

    /**
     * Record staff's answer: this is the same family as the earlier record, or,
     * with null, none of the earlier records are. Nothing else is copied.
     */
    public function linkToEarlier(?self $earlier): void
    {
        DB::transaction(function () use ($earlier) {
            $this->forceFill(['previous_family_id' => $earlier?->id, 'earlier_family_checked' => true])->save();

            foreach ($this->children as $child) {
                $sameName = $earlier?->children
                    ->filter(fn (Child $other) => Str::lower($other->first_name) === Str::lower($child->first_name));

                $child->forceFill(['previous_child_id' => $sameName?->count() === 1 ? $sameName->first()->id : null])->save();
            }
        });
    }

    /**
     * Find families by guardian, phone, child's name, a family or child number, or the code on a bag tag or appointment card.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $query) use ($search) {
            $query->where(fn (Builder $query) => self::whereName($query, $search, 'guardian_first_name', 'guardian_last_name'))
                ->orWhereLike('phone', "%{$search}%")
                ->orWhereHas('allPrintRuns', fn (Builder $query) => $query->where('family_print_run.tag_code', Barcode::plain($search)))
                ->orWhereHas('paperForm', fn (Builder $query) => $query->where('code', Barcode::plain($search)))
                ->orWhereHas('children', fn (Builder $query) => self::whereName($query, $search, 'first_name', 'last_name'))
                ->orWhere(fn (Builder $query) => $query->whereFullNumber($search));
        });
    }

    /**
     * Every word must be in the first or last name, so "maria exa" finds Maria Example.
     *
     * @param  Builder<covariant Model>  $query
     */
    private static function whereName(Builder $query, string $search, string $first, string $last): void
    {
        foreach (preg_split('/\s+/u', trim($search)) as $word) {
            $query->where(fn (Builder $query) => $query->whereLike($first, "%{$word}%")->orWhereLike($last, "%{$word}%"));
        }
    }

    /**
     * Match a number as people write it: 27001 for a family, 27001-0001 for a child.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWhereFullNumber(Builder $query, string $number): void
    {
        if (! preg_match('/^(\d{2})(\d{3,6})(?:-(\d{1,6}))?$/', trim($number), $parts)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('number', (int) $parts[2])
            ->whereHas('programYear', fn (Builder $query) => $query->where('year', 2000 + (int) $parts[1]))
            ->when(isset($parts[3]), fn (Builder $query) => $query
                ->whereHas('children', fn (Builder $query) => $query->where('number', (int) $parts[3])));
    }
}
