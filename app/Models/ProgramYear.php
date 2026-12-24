<?php

namespace App\Models;

use App\Support\Address;
use Database\Factories\ProgramYearFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One run of the angel tree program. Households, children and tags belong to a
 * program year, so starting a new year leaves the old records untouched.
 *
 * is_current is not fillable on purpose: use makeCurrent(). Nor are the
 * last_..._number columns: use takeNextNumber().
 */
#[Fillable(['year', 'registration_opens_on', 'registration_closes_on', 'return_deadline', 'appointment_minutes', 'households_per_appointment', 'child_age_limit'])]
class ProgramYear extends Model
{
    /** @use HasFactory<ProgramYearFactory> */
    use HasFactory;

    /** How an appointment time is written in the database. */
    public const APPOINTMENT_FORMAT = 'Y-m-d H:i:s';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'registration_opens_on' => 'date',
            'registration_closes_on' => 'date',
            'return_deadline' => 'date',
            'appointment_minutes' => 'integer',
            'households_per_appointment' => 'integer',
            'child_age_limit' => 'integer',
            'is_current' => 'boolean',
        ];
    }

    /** @return HasMany<PickupDay, $this> */
    public function pickupDays(): HasMany
    {
        return $this->hasMany(PickupDay::class)->orderBy('date')->orderBy('opens_at');
    }

    /** @return HasMany<GiftCardAmount, $this> */
    public function giftCardAmounts(): HasMany
    {
        return $this->hasMany(GiftCardAmount::class)->orderBy('people');
    }

    /**
     * The gift card for a household with this many people. A size that is not on the list
     * gets the amount of the next smaller one.
     *
     * @return float|null Null when this year has no gift cards.
     */
    public function giftCardAmountFor(int $people): ?float
    {
        return $this->giftCardAmounts->last(fn (GiftCardAmount $amount) => $amount->people <= $people)?->amount;
    }

    /** @return BelongsToMany<Location, $this> */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)
            ->using(LocationYear::class)
            ->withPivot('finished_at', 'finished_by');
    }

    /**
     * Say that a location's leftover tags are all scanned. From then on it is known how many were taken.
     *
     * Tags went there, so it takes part in this year, also when someone took it off the list since.
     */
    public function finishLocation(Location $location, User $user): void
    {
        $this->locations()->syncWithoutDetaching([$location->id => ['finished_at' => now(), 'finished_by' => $user->id]]);
    }

    /** For a location that was marked finished by mistake, or that gets more tags. */
    public function reopenLocation(Location $location): void
    {
        $this->locations()->updateExistingPivot($location->id, ['finished_at' => null, 'finished_by' => null]);
    }

    /** Who finished the location, and when. Null while it isn't. */
    public function finishOf(Location $location): ?LocationYear
    {
        return $this->locations()->wherePivotNotNull('finished_at')->find($location->id)?->pivot;
    }

    /**
     * The locations tags can be sent to.
     *
     * @return BelongsToMany<Location, $this>
     */
    public function tagLocations(): BelongsToMany
    {
        return $this->locations()
            ->where('displays_tags', true)
            ->where('is_active', true)
            ->orderBy('name');
    }

    /** @return HasMany<Household, $this> */
    public function households(): HasMany
    {
        return $this->hasMany(Household::class);
    }

    /** @return HasMany<PrintRun, $this> */
    public function printRuns(): HasMany
    {
        return $this->hasMany(PrintRun::class);
    }

    public static function current(): ?self
    {
        return self::query()->where('is_current', true)->first();
    }

    /** How old someone is on a day, normally today, or was at Christmas once this program year is over. */
    public function ageOf(Carbon $birthday, ?Carbon $on = null): int
    {
        $christmas = Carbon::create($this->year, 12, 25);

        return (int) $birthday->diffInYears(($on ?? today())->copy()->startOfDay()->min($christmas));
    }

    /** Make this the year the program is working on, in place of any other. */
    public function makeCurrent(): void
    {
        DB::transaction(function () {
            self::query()->where('is_current', true)->whereKeyNot($this->getKey())->update(['is_current' => false]);

            $this->forceFill(['is_current' => true])->save();
        });
    }

    /**
     * Give out the next household or child number.
     *
     * The database locks this row while it adds one, so two people saving at
     * the same moment always get different numbers.
     *
     * @param  'last_household_number'|'last_child_number'  $counter
     */
    public function takeNextNumber(string $counter): int
    {
        return DB::transaction(function () use ($counter) {
            self::query()->whereKey($this->getKey())->increment($counter);

            return (int) self::query()->whereKey($this->getKey())->value($counter);
        });
    }

    /**
     * Every appointment time in this year's pickup hours, in order.
     *
     * @return Collection<int, Carbon>
     */
    public function appointmentTimes(): Collection
    {
        return $this->pickupDays
            ->flatMap(function (PickupDay $day) {
                $times = [];
                $time = $day->date->copy()->setTimeFromTimeString($day->opens_at);
                $closes = $day->date->copy()->setTimeFromTimeString($day->closes_at);

                while ($time->copy()->addMinutes($this->appointment_minutes)->lte($closes)) {
                    $times[] = $time->copy();
                    $time->addMinutes($this->appointment_minutes);
                }

                return $times;
            })
            ->unique(fn (Carbon $time) => $time->format(self::APPOINTMENT_FORMAT))
            ->sort()
            ->values()
            ->toBase();
    }

    /**
     * Households already registered this year at an address. A missing zip code matches any.
     *
     * @return Collection<int, Household>
     */
    public function householdsAt(?string $address, ?string $address2 = null, ?string $zip = null, ?Household $except = null): Collection
    {
        if (blank($address)) {
            return collect();
        }

        return $this->households()
            ->whereNotNull('address')
            ->when($except, fn (Builder $query) => $query->whereKeyNot($except->getKey()))
            ->orderBy('number')
            ->get()
            ->filter(fn (Household $household) => Address::isSame("{$household->address} {$household->address_2}", "{$address} {$address2}")
                && (blank($zip) || blank($household->zip) || substr($household->zip, 0, 5) === substr($zip, 0, 5)))
            ->each->setRelation('programYear', $this)
            ->values()
            ->toBase();
    }

    /** The earliest appointment still to come that has room for another household. */
    public function nextOpenAppointment(): ?Carbon
    {
        $bookings = $this->households()
            ->whereNotNull('pickup_at')
            ->toBase()
            ->selectRaw('pickup_at, count(*) as bookings')
            ->groupBy('pickup_at')
            ->pluck('bookings', 'pickup_at');

        return $this->appointmentTimes()->first(fn (Carbon $time) => $time->isFuture()
            && $bookings->get($time->format(self::APPOINTMENT_FORMAT), 0) < $this->households_per_appointment);
    }
}
