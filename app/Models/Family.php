<?php

namespace App\Models;

use App\Enums\NoteType;
use App\Support\Barcode;
use App\Support\Phone;
use Closure;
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
use Illuminate\Support\Facades\DB;

/**
 * One household's registration for one program year. Everyone in it shares the
 * address. A family that comes back another year gets a new record.
 *
 * number, pickup_at, completed_at and the check-in columns are not fillable on
 * purpose: the number is given out when the record is created, complete() sets the
 * next two, and checkIn() sets the rest. callUp() and markPickedUp() set the ones after that.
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
            'checked_in_at' => 'datetime',
            'arrived_late' => 'boolean',
            'called_up_at' => 'datetime',
            'picked_up_at' => 'datetime',
        ];
    }

    /** @return Attribute<string|null, string|null> */
    protected function phone(): Attribute
    {
        return Attribute::set(fn (?string $value) => Phone::format($value));
    }

    /** @return BelongsTo<ProgramYear, $this> */
    public function programYear(): BelongsTo
    {
        return $this->belongsTo(ProgramYear::class);
    }

    /** @return BelongsTo<User, $this> */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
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

    /**
     * What was changed since the registration was finished, newest first.
     *
     * @return HasMany<Note, $this>
     */
    public function changeNotes(): HasMany
    {
        return $this->hasMany(Note::class)->withAttributes(['type' => NoteType::Change])->latest('id');
    }

    /** @return HasOne<Note, $this> */
    public function registrationNote(): HasOne
    {
        return $this->hasOne(Note::class)->withAttributes(['type' => NoteType::Registration]);
    }

    /**
     * The appointment cards the family took home. Scanning any of them on pickup day finds the family.
     *
     * @return HasMany<PaperForm, $this>
     */
    public function paperForms(): HasMany
    {
        return $this->hasMany(PaperForm::class)->orderBy('id');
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

    /**
     * This year's families called up today that don't have their bag yet, the first one called first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCalledUp(Builder $query): void
    {
        $query->whereRelation('programYear', 'is_current', true)
            ->whereBetween('called_up_at', [today(), today()->endOfDay()])
            ->whereNull('picked_up_at')
            ->orderBy('called_up_at')
            ->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function calledUpBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'called_up_by');
    }

    /** @return BelongsTo<User, $this> */
    public function pickedUpBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picked_up_by');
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
     * Put the family on today's waiting list.
     *
     * @return bool False when it is already on it. It then keeps its arrival time.
     */
    public function checkIn(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            // Lock the row, so two people scanning the same family cannot both check it in.
            $this->setRawAttributes(self::query()->lockForUpdate()->findOrFail($this->id)->getAttributes(), sync: true);

            if ($this->isCheckedIn() || $this->isPickedUp()) {
                return false;
            }

            return $this->forceFill([
                // Called up on an earlier day, but it never came for its bag.
                'called_up_at' => null,
                'called_up_by' => null,
                'checked_in_at' => now(),
                'checked_in_by' => $user->id,
                'arrived_late' => $this->appointmentEndsAt()->lte(now()),
            ])->save();
        });
    }

    /**
     * Take the family off the waiting list again, for one that was checked in by mistake.
     *
     * @return bool False when it was called up already. Undo that first.
     */
    public function undoCheckIn(): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => ! $this->isCalledUp() && ! $this->isPickedUp(),
            to: ['checked_in_at' => null, 'checked_in_by' => null, 'arrived_late' => false],
        );
    }

    /** Checked in today. One from an earlier day no longer counts, as nobody waits overnight. */
    public function isCheckedIn(): bool
    {
        return $this->checked_in_at?->isToday() ?? false;
    }

    /**
     * Call a waiting family up to get its bag. The bag number then shows in the warehouse.
     *
     * @return bool False when it is not waiting, such as when someone else just called it up.
     */
    public function callUp(User $user): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => $this->isCheckedIn() && ! $this->isCalledUp() && ! $this->isPickedUp(),
            to: ['called_up_at' => now(), 'called_up_by' => $user->id],
        );
    }

    /**
     * Put a family that was called up back in its place on the waiting list.
     *
     * @return bool False when it is not called up, or already has its bag.
     */
    public function undoCallUp(): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => $this->isCalledUp(),
            to: ['called_up_at' => null, 'called_up_by' => null],
        );
    }

    /**
     * The family has its bag. The bag number then leaves the warehouse display.
     *
     * @return bool False when it is not called up, such as when someone else already clicked it.
     */
    public function markPickedUp(User $user): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => $this->isCalledUp(),
            to: ['picked_up_at' => now(), 'picked_up_by' => $user->id],
        );
    }

    /** Back to called up, for a bag that was marked as picked up by mistake. */
    public function undoPickedUp(): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => $this->isPickedUp(),
            to: ['picked_up_at' => null, 'picked_up_by' => null],
        );
    }

    /**
     * Make a change if the family is still at the right step. Several people work on
     * pickup day at once, so it looks at the newest data and locks it until it is done.
     *
     * @param  Closure(): bool  $when
     * @param  array<string, mixed>  $to
     */
    private function changeOnPickupDay(Closure $when, array $to): bool
    {
        return DB::transaction(function () use ($when, $to) {
            $this->setRawAttributes(self::query()->lockForUpdate()->findOrFail($this->id)->getAttributes(), sync: true);

            return $when() && $this->forceFill($to)->save();
        });
    }

    /** Called up today, and still waiting for its bag. */
    public function isCalledUp(): bool
    {
        return ($this->called_up_at?->isToday() ?? false) && ! $this->isPickedUp();
    }

    public function isPickedUp(): bool
    {
        return $this->picked_up_at !== null;
    }

    /** When the family's time slot is over. Arriving from then on is late. */
    public function appointmentEndsAt(): ?Carbon
    {
        return $this->pickup_at?->copy()->addMinutes($this->programYear->appointment_minutes);
    }

    /**
     * This year's families that are checked in today and not called up yet, the one to call next first.
     *
     * Families go by appointment time, then by family number. Late ones wait until every
     * on-time family whose appointment has started was called, and then go before families
     * that are early for a later appointment.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereRelation('programYear', 'is_current', true)
            ->whereBetween('checked_in_at', [today(), today()->endOfDay()])
            ->whereNull('called_up_at')
            ->whereNull('picked_up_at')
            ->orderByRaw('case when arrived_late then 2 when pickup_at <= ? then 1 else 3 end', [now()->format(ProgramYear::APPOINTMENT_FORMAT)])
            ->orderBy('pickup_at')
            ->orderBy('number');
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
                // A whole number, however it is typed.
                ->when(strlen(Phone::digits($search)) >= 10, fn (Builder $query) => $query->orWhere('phone', Phone::format($search)))
                ->orWhereHas('paperForms', fn (Builder $query) => $query->where('code', Barcode::plain($search)))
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
