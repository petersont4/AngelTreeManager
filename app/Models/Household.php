<?php

namespace App\Models;

use App\Enums\HouseholdStatus;
use App\Enums\NoteType;
use App\Enums\PickupItem;
use App\Models\Concerns\HasAddress;
use App\Support\Barcode;
use App\Support\PersonName;
use App\Support\Phone;
use Closure;
use Database\Factories\HouseholdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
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
 * address. A household that comes back another year gets a new record.
 *
 * number, pickup_at, completed_at and the check-in columns are not fillable on
 * purpose: the number is given out when the record is created, complete() sets the
 * next two, and checkIn() sets the rest. callUp(), checkPickupId() and markPickedUp() set the ones after that.
 */
#[Fillable(['program_year_id', 'guardian_first_name', 'guardian_last_name', 'guardian_relationship', 'guardian_birthday', 'address', 'address_2', 'city', 'state', 'zip', 'phone', 'email', 'id_checked'])]
class Household extends Model
{
    /** @use HasFactory<HouseholdFactory> */
    use HasAddress, HasFactory;

    protected static function booted(): void
    {
        static::creating(function (self $household) {
            $household->number ??= $household->programYear->takeNextNumber('last_household_number');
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
            'bag_ready_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'arrived_late' => 'boolean',
            'called_up_at' => 'datetime',
            'pickup_id_checked_at' => 'datetime',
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
     * The appointment cards the household took home. Scanning any of them on pickup day finds the household.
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
     * The times this household's bag tag was printed, newest first.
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
     * Who marked the household's bag ready.
     *
     * @return BelongsTo<User, $this>
     */
    public function bagReadyBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bag_ready_by');
    }

    public function isBagReady(): bool
    {
        return $this->bag_ready_at !== null;
    }

    /**
     * The wishes that still keep the bag from being ready: the gift is not back, and nothing was put in its place.
     *
     * @return Collection<int, Wish>
     */
    public function missingWishes(): Collection
    {
        return Wish::query()
            ->with('child.household.programYear')
            ->whereHas('child', fn (Builder $query) => $query->where('household_id', $this->id))
            ->whereNot(fn (Builder $query) => $query->received())
            ->notSubstituted()
            ->get()
            ->sortBy(fn (Wish $wish) => [$wish->child->number, $wish->position])
            ->values();
    }

    /**
     * The wishes that something else was put in the bag for.
     *
     * @return Collection<int, Wish>
     */
    public function substitutedWishes(): Collection
    {
        return Wish::query()
            ->with('child.household.programYear')
            ->whereHas('child', fn (Builder $query) => $query->where('household_id', $this->id))
            ->substituted()
            ->get()
            ->sortBy(fn (Wish $wish) => [$wish->child->number, $wish->position])
            ->values();
    }

    /**
     * Mark the bag ready, if every gift is in it.
     *
     * @param  array<int>  $substituted  The missing wishes that staff confirmed something else was put in for.
     * @return bool False when a wish is missing that nobody confirmed. Nothing is saved then.
     */
    public function markBagReady(User $user, array $substituted = []): bool
    {
        return DB::transaction(function () use ($user, $substituted) {
            // Lock the row, so two people with the same bag cannot both mark it.
            $household = self::query()->lockForUpdate()->findOrFail($this->id);

            if ($household->isBagReady()) {
                $this->refresh();

                return true;
            }

            $missing = $household->missingWishes();

            if ($missing->except($substituted)->isNotEmpty()) {
                return false;
            }

            $missing->each(fn (Wish $wish) => $wish->forceFill([
                'substituted_at' => now(),
                'substituted_by' => $user->id,
            ])->save());

            // Read the row again first, for the counts that the database fills in on a new household.
            return $this->refresh()->forceFill(['bag_ready_at' => now(), 'bag_ready_by' => $user->id])->save();
        });
    }

    /** Take the mark back when it was a mistake. Its substitutes and its bags have to be entered again. */
    public function markBagNotReady(): void
    {
        DB::transaction(function () {
            Wish::query()
                ->whereIn('child_id', $this->children()->reorder()->select('id'))
                ->update(['substituted_at' => null, 'substituted_by' => null]);

            $this->forceFill(['bag_ready_at' => null, 'bag_ready_by' => null]);

            foreach (PickupItem::cases() as $item) {
                $this->forceFill([$item->column() => $item->fewest()]);
            }

            $this->save();
        });
    }

    /**
     * Count one more or one less of something the household gets.
     *
     * @return bool False when the bag is not marked ready, or there can't be that many.
     */
    public function changePickupItem(PickupItem $item, int $by): bool
    {
        return DB::transaction(function () use ($item, $by) {
            // Lock the row, so quick taps on two devices are all counted.
            $this->setRawAttributes(self::query()->lockForUpdate()->findOrFail($this->id)->getAttributes(), sync: true);

            $count = $this->{$item->column()} + $by;

            if (! $this->isBagReady() || $count < $item->fewest() || $count > PickupItem::MOST) {
                return false;
            }

            return $this->forceFill([$item->column() => $count])->save();
        });
    }

    /** What to bring out for the household, such as "2 bags + bike". Null until its bag is marked ready. */
    public function pickupItems(): ?string
    {
        if (! $this->isBagReady()) {
            return null;
        }

        return collect(PickupItem::cases())
            ->filter(fn (PickupItem $item) => $this->{$item->column()} > 0)
            ->map(fn (PickupItem $item) => $item->describe($this->{$item->column()}))
            ->implode(' + ');
    }

    /** Whether this printed copy of the bag tag is from a printing that was cancelled. */
    public function isBagCodeCancelled(string $code): bool
    {
        return $this->allPrintRuns()
            ->where('household_print_run.tag_code', Barcode::plain($code))
            ->whereNotNull('cancelled_at')
            ->exists();
    }

    /** Find the household by any code its bag tag ever had, also one that was replaced. */
    public static function findByBagCode(string $code): ?self
    {
        return self::query()
            ->whereHas('allPrintRuns', fn (Builder $query) => $query->where('household_print_run.tag_code', Barcode::plain($code)))
            ->first();
    }

    /** The code on the newest bag tag. Null when none was printed, or every printing was cancelled. */
    public function currentBagCode(): ?string
    {
        return $this->printRuns()->first()?->pivot->tag_code;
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
     * This year's households called up today that don't have their bag yet, the first one called first.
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
    public function pickupIdCheckedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pickup_id_checked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function pickedUpBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picked_up_by');
    }

    /**
     * The gift card the household got, with its signature.
     *
     * @return HasOne<GiftCard, $this>
     */
    public function giftCard(): HasOne
    {
        return $this->hasOne(GiftCard::class);
    }

    /** How many people the household counts as for its gift card: the guardian, the children and everyone else in the household. */
    public function householdSize(): int
    {
        // A list of households can count them all at once, with withCount().
        return 1
            + ($this->children_count ?? $this->children()->count())
            + ($this->household_members_count ?? $this->householdMembers()->count());
    }

    /**
     * How much the household's gift card is for. Once it was given, this stays what it was.
     *
     * @return float|null Null when this year has no gift cards.
     */
    public function giftCardAmount(): ?float
    {
        return $this->giftCard->amount ?? $this->programYear->giftCardAmountFor($this->householdSize());
    }

    protected function guardianName(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->guardian_first_name} {$this->guardian_last_name}"));
    }

    /** The number people see, such as 27001: the year, then the household. */
    protected function fullNumber(): Attribute
    {
        return Attribute::get(fn () => sprintf('%02d%03d', $this->programYear->year % 100, $this->number));
    }

    public function isComplete(): bool
    {
        return $this->completed_at !== null;
    }

    /** @return Attribute<HouseholdStatus, never> */
    protected function status(): Attribute
    {
        return Attribute::get(fn () => match (true) {
            $this->isPickedUp() => HouseholdStatus::PickedUp,
            $this->isComplete() => HouseholdStatus::Finished,
            default => HouseholdStatus::NotFinished,
        });
    }

    /**
     * The households that show this status.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWhereStatus(Builder $query, HouseholdStatus $status): void
    {
        match ($status) {
            HouseholdStatus::PickedUp => $query->whereNotNull('picked_up_at'),
            HouseholdStatus::Finished => $query->whereNotNull('completed_at')->whereNull('picked_up_at'),
            HouseholdStatus::NotFinished => $query->whereNull('completed_at')->whereNull('picked_up_at'),
        };
    }

    /**
     * From the start of the registration to the pickup.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByStatus(Builder $query, string $direction = 'asc'): void
    {
        $query->orderBy(DB::raw('case when picked_up_at is not null then 3 when completed_at is not null then 2 else 1 end'), $direction);
    }

    /**
     * By the number people see: the year, then the household.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByFullNumber(Builder $query, string $direction = 'asc'): void
    {
        $query
            ->orderBy(ProgramYear::query()->select('year')->whereColumn('program_years.id', 'households.program_year_id'), $direction)
            ->orderBy('number', $direction);
    }

    /**
     * By the last name, then the first name, of the child with the lowest number.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByFirstChild(Builder $query, string $direction = 'asc'): void
    {
        foreach (['last_name', 'first_name'] as $name) {
            $query->orderBy(
                Child::query()->selectRaw("lower({$name})")->whereColumn('household_id', 'households.id')->orderBy('number')->limit(1),
                $direction,
            );
        }
    }

    /**
     * Households whose ID was checked go first.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByPickupIdChecked(Builder $query, string $direction = 'asc'): void
    {
        $query->orderBy(DB::raw('case when pickup_id_checked_at is null then 1 else 0 end'), $direction);
    }

    /**
     * The database's version of giftCardAmount().
     *
     * @param  Builder<self>  $query
     */
    public function scopeOrderByGiftCardAmount(Builder $query, string $direction = 'asc'): void
    {
        $given = GiftCard::query()->select('amount')->whereColumn('household_id', 'households.id');

        $size = '1 + (select count(*) from children where household_id = households.id)'
            .' + (select count(*) from household_members where household_id = households.id)';

        $forSize = GiftCardAmount::query()
            ->select('amount')
            ->whereColumn('program_year_id', 'households.program_year_id')
            ->whereRaw("people <= {$size}")
            ->orderByDesc('people')
            ->limit(1);

        $query->orderBy(DB::raw("coalesce(({$given->toSql()}), ({$forSize->toSql()}))"), $direction);
    }

    /**
     * Finish the registration and give the household the next open pickup time.
     *
     * @return bool False when every pickup time is taken. The household then stays unfinished.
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

    /** Give the household the next open pickup time, in place of any it had. */
    public function assignPickupTime(): bool
    {
        return DB::transaction(function () {
            // Lock the year, so two households finishing together cannot both take the last place.
            $time = ProgramYear::query()->lockForUpdate()->findOrFail($this->program_year_id)->nextOpenAppointment();

            return $time !== null && $this->forceFill(['pickup_at' => $time])->save();
        });
    }

    /** True when the pickup hours were changed after this household got its time. */
    public function needsNewPickupTime(): bool
    {
        return $this->pickup_at !== null
            && ! $this->programYear->appointmentTimes()->contains(fn (Carbon $time) => $time->equalTo($this->pickup_at));
    }

    /**
     * Households for which needsNewPickupTime() is true.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOutsidePickupHours(Builder $query, ?ProgramYear $year): void
    {
        $query->where('program_year_id', $year?->id)
            ->whereNotNull('pickup_at')
            ->whereNotIn('pickup_at', $year?->appointmentTimes() ?? []);
    }

    /**
     * Put the household on today's waiting list.
     *
     * @return bool False when it is already on it. It then keeps its arrival time.
     */
    public function checkIn(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            // Lock the row, so two people scanning the same household cannot both check it in.
            $this->setRawAttributes(self::query()->lockForUpdate()->findOrFail($this->id)->getAttributes(), sync: true);

            if ($this->isCheckedIn() || $this->isPickedUp()) {
                return false;
            }

            return $this->forceFill([
                // Called up on an earlier day, but it never came for its bag.
                'called_up_at' => null,
                'called_up_by' => null,
                'pickup_id_checked_at' => null,
                'pickup_id_checked_by' => null,
                'checked_in_at' => now(),
                'checked_in_by' => $user->id,
                'arrived_late' => $this->appointmentEndsAt()->lte(now()),
            ])->save();
        });
    }

    /**
     * Take the household off the waiting list again, for one that was checked in by mistake.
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
     * Call a waiting household up to get its bag. The bag number then shows in the warehouse.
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
     * Put a household that was called up back in its place on the waiting list.
     *
     * @return bool False when it is not called up, or already has its bag.
     */
    public function undoCallUp(): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => $this->isCalledUp(),
            to: ['called_up_at' => null, 'called_up_by' => null, 'pickup_id_checked_at' => null, 'pickup_id_checked_by' => null],
        );
    }

    /**
     * Someone compared the name to the ID of the person who came up.
     *
     * @return bool False when the household is not called up, or its ID was already checked.
     */
    public function checkPickupId(User $user): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => $this->isCalledUp() && ! $this->isPickupIdChecked(),
            to: ['pickup_id_checked_at' => now(), 'pickup_id_checked_by' => $user->id],
        );
    }

    /** For an ID that was marked as checked by mistake. */
    public function undoPickupIdCheck(): bool
    {
        return $this->changeOnPickupDay(
            when: fn () => $this->isCalledUp() && $this->isPickupIdChecked(),
            to: ['pickup_id_checked_at' => null, 'pickup_id_checked_by' => null],
        );
    }

    /**
     * The household has its gift card and its bag, and signed. The bag number then leaves the warehouse display.
     *
     * The gift card is saved with it, unless this year has none.
     *
     * @return bool False when nothing was saved: the household is not called up any more, such as when someone else already
     *              clicked it, its ID is not checked, or the last 4 digits or the signature are missing.
     */
    public function markPickedUp(User $user, ?string $lastFour = null, ?string $signature = null): bool
    {
        return DB::transaction(function () use ($user, $lastFour, $signature) {
            $amount = $this->giftCardAmount();

            if ($amount !== null && ! (GiftCard::isLastFour($lastFour) && GiftCard::isSignature($signature))) {
                return false;
            }

            $isSaved = $this->changeOnPickupDay(
                when: fn () => $this->isCalledUp() && $this->isPickupIdChecked(),
                to: ['picked_up_at' => now(), 'picked_up_by' => $user->id],
            );

            if ($isSaved && $amount !== null) {
                // There is one already if the pickup was undone, which was possible before 0.30.1.
                $this->giftCard()->updateOrCreate([], [
                    'amount' => $amount,
                    'last_four' => $lastFour,
                    'signature' => $signature,
                    'given_by' => $user->id,
                ]);
                $this->unsetRelation('giftCard');
            }

            return $isSaved;
        });
    }

    /**
     * Make a change if the household is still at the right step. Several people work on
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

    public function isPickupIdChecked(): bool
    {
        return $this->pickup_id_checked_at !== null;
    }

    public function isPickedUp(): bool
    {
        return $this->picked_up_at !== null;
    }

    /** When the household's time slot is over. Arriving from then on is late. */
    public function appointmentEndsAt(): ?Carbon
    {
        return $this->pickup_at?->copy()->addMinutes($this->programYear->appointment_minutes);
    }

    /**
     * This year's households that are checked in today and not called up yet, the one to call next first.
     *
     * Households go by appointment time, then by household number. Late ones wait until every
     * on-time household whose appointment has started was called, and then go before households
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
            ->inCallingOrder();
    }

    /**
     * The order that scopeWaiting() describes.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInCallingOrder(Builder $query): void
    {
        $query
            ->orderByRaw('case when arrived_late then 2 when pickup_at <= ? then 1 else 3 end', [now()->format(ProgramYear::APPOINTMENT_FORMAT)])
            ->orderBy('pickup_at')
            ->orderBy('number');
    }

    /**
     * Find households by the name of anyone in the household, phone, a household or child number, or the code on a bag tag or appointment card.
     *
     * @param  Builder<self>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $query) use ($search) {
            $query->where(fn (Builder $query) => PersonName::search($query, $search, 'guardian_first_name', 'guardian_last_name'))
                ->orWhereLike('phone', "%{$search}%")
                ->orWhere(fn (Builder $query) => $query->whereCode($search))
                // A whole number, however it is typed.
                ->when(strlen(Phone::digits($search)) >= 10, fn (Builder $query) => $query->orWhere('phone', Phone::format($search)))
                ->orWhereHas('children', fn (Builder $query) => PersonName::search($query, $search))
                ->orWhereHas('householdMembers', fn (Builder $query) => PersonName::search($query, $search))
                ->orWhere(fn (Builder $query) => $query->whereFullNumber($search));
        });
    }

    /**
     * The household that has this bag tag or appointment card. Any bag tag it ever had counts, so a replaced one is still recognized.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWhereCode(Builder $query, string $code): void
    {
        $query->where(fn (Builder $query) => $query
            ->whereHas('allPrintRuns', fn (Builder $query) => $query->where('household_print_run.tag_code', Barcode::plain($code)))
            ->orWhereHas('paperForms', fn (Builder $query) => $query->where('code', Barcode::plain($code))));
    }

    /**
     * Match a number as people write it: 27001 for a household, 27001-0001 for a child.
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
