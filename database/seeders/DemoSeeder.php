<?php

namespace Database\Seeders;

use App\Enums\Gender;
use App\Enums\PickupItem;
use App\Enums\TagStepType;
use App\Filament\Alert;
use App\Models\Child;
use App\Models\ForgottenAngelTag;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Location;
use App\Models\Note;
use App\Models\PaperForm;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\TagStep;
use App\Models\User;
use App\Models\Wish;
use App\Support\HouseholdChanges;
use Closure;
use Database\Factories\ChildFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fills an empty test site with one program year of made-up data, in the middle of its pickup day.
 *
 * FOR TEST SITES ONLY: the password of every account is the same as its username. Nothing runs
 * this by itself, and it refuses when the site has anything in it. See the README.
 *
 * The dates count from the moment it runs. Households are handled in the order of their numbers:
 * the first ones have their gifts back and their bags ready, the last ones came in after the
 * tags were printed.
 */
class DemoSeeder extends Seeder
{
    /** All of them together, also the unfinished interviews. */
    private const HOUSEHOLDS = 500;

    private const CHILDREN = 2000;

    private const UNFINISHED_INTERVIEWS = 5;

    /** The share of the finished households' gift tags and bag tags that were printed. */
    private const PRINTED = 0.9;

    private const READY_BAGS = 300;

    private const MOST_CHILDREN = 12;

    /** How many households of every 20 have 1, 2, 3 and 4 guardians. */
    private const GUARDIANS = [1 => 5, 2 => 10, 3 => 3, 4 => 2];

    /** The gift card for a household with this many people. */
    private const GIFT_CARDS = [1 => 25, 3 => 50, 5 => 75, 7 => 100];

    private Carbon $now;

    private User $staff;

    private ProgramYear $year;

    private int $lastHouseholdNumber = 0;

    private int $lastChildNumber = 0;

    public function run(): void
    {
        if (User::query()->exists() || ProgramYear::query()->exists() || Location::query()->exists()) {
            $this->command?->error('This site already has data in it, so no demo data was added.');

            return;
        }

        $this->call(RolesAndPermissionsSeeder::class);

        $this->now = now();

        DB::transaction(function () {
            $this->addAccounts();
            $this->addYear();
            $this->addHouseholds();

            // Count the new records, or PostgreSQL searches them the slow way.
            DB::statement('analyze');

            $this->printTags();
            $this->returnTags();
            $this->addForgottenAngels();
            $this->changeHouseholds();
            $this->collectLeftoverTags();
            $this->fillBags();
            $this->runPickupDay();
        });

        $this->command?->info('Demo data added. Log in as admin, staff, volunteer, warehouse or waitingroom.');
        $this->command?->warn('Each password is the same as the username, all in lowercase. Never use this site for real households.');
    }

    private function addAccounts(): void
    {
        $accounts = [
            'admin' => ['Alex Admin', Role::ADMINISTRATOR],
            'staff' => ['Sam Staff', 'Staff'],
            'volunteer' => ['Val Volunteer', 'Volunteer'],
            'warehouse' => ['Warehouse', 'Warehouse display'],
            'waitingroom' => ['WaitingRoom', 'Waiting room display'],
        ];

        foreach ($accounts as $username => [$name, $role]) {
            User::factory()
                ->create(['name' => $name, 'username' => $username, 'email' => null, 'password' => $username])
                ->assignRole($role);
        }

        $this->staff = User::query()->where('username', 'staff')->sole();
    }

    private function addYear(): void
    {
        $locations = Location::factory()->count(10)->sequence(
            ['name' => 'Center Mall'],
            ['name' => 'First Street Bank'],
            ['name' => 'Hilltop Grocery'],
            ['name' => 'Lakeside Sporting Goods'],
            ['name' => 'Main Street Hardware'],
            ['name' => 'Northgate Department Store'],
            ['name' => 'Oak Avenue Bookstore'],
            ['name' => 'Riverside Pharmacy'],
            ['name' => 'Sunset Garden Center'],
            // Gifts can be returned here, but it puts no tags out.
            ['name' => 'Program Office', 'displays_tags' => false],
        )->sequence(fn () => $this->town())->create();

        $year = ProgramYear::factory()->hasAttached($locations)->create([
            'year' => $this->now->year,
            'registration_opens_on' => $this->daysAgo(42),
            'registration_closes_on' => $this->daysAgo(15),
            'return_deadline' => $this->daysAgo(3),
        ]);

        // Pickup started up to three hours ago and goes on for three more. The second day has room for everyone else.
        $hour = $this->now->hour;
        $year->pickupDays()->createMany([
            [
                'date' => $this->now->copy()->startOfDay(),
                'opens_at' => sprintf('%02d:00', max(0, $hour - 3)),
                'closes_at' => $hour < 21 ? sprintf('%02d:00', $hour + 3) : '23:55',
            ],
            ['date' => $this->now->copy()->startOfDay()->addDay(), 'opens_at' => '09:00', 'closes_at' => '17:00'],
        ]);

        foreach (self::GIFT_CARDS as $people => $amount) {
            $year->giftCardAmounts()->create(['people' => $people, 'amount' => $amount]);
        }

        $year->makeCurrent();

        // Read it again, for the starting values that the database fills in.
        $this->year = $year->refresh();
    }

    private function addHouseholds(): void
    {
        $finished = self::HOUSEHOLDS - self::UNFINISHED_INTERVIEWS;
        $children = $this->childrenPerHousehold($finished, self::CHILDREN - self::UNFINISHED_INTERVIEWS);
        $guardians = collect(self::GUARDIANS)->flatMap(fn (int $times, int $count) => array_fill(0, $times, $count));
        $beforePrinting = $this->printedShareOf($finished);

        foreach ($children as $index => $count) {
            // The households without printed tags registered after the printing.
            $day = $index < $beforePrinting
                ? 42 - intdiv($index * 17, $beforePrinting)
                : 21 - intdiv(($index - $beforePrinting) * 6, $finished - $beforePrinting);

            Carbon::withTestNow(
                $this->daysAgo($day, 9 + $index % 8, 15),
                fn () => $this->addHousehold($index, $count, $guardians->random()),
            );
        }

        $unfinished = Carbon::withTestNow($this->daysAgo(15, 16), fn () => Household::factory()
            ->count(self::UNFINISHED_INTERVIEWS)
            ->for($this->year)
            ->sequence(fn () => ['number' => ++$this->lastHouseholdNumber])
            ->has($this->numberedChildren()->state(['shirt_size' => null, 'pants_size' => null, 'shoe_size' => null]), 'children')
            ->create($this->town()));

        $this->year->forceFill([
            'last_household_number' => $this->lastHouseholdNumber,
            'last_child_number' => $this->lastChildNumber,
        ])->save();

        Carbon::withTestNow($this->daysAgo(1, 16), fn () => Alert::noPickupTimesLeft($unfinished->first(), toldAlready: $this->staff));

        // Appointment cards that nobody has yet.
        PaperForm::factory()->count(20)->for($this->staff)->create(['batch' => (string) Str::ulid()]);
    }

    /** Numbered here, because asking the year for the next number thousands of times in a row is slow. */
    private function numberedChildren(): ChildFactory
    {
        return Child::factory()->sequence(fn () => ['number' => ++$this->lastChildNumber]);
    }

    /** A finished registration: children with their wishes, the other guardians, mostly a card, and now and then a note. */
    private function addHousehold(int $index, int $children, int $guardians): void
    {
        $household = Household::factory()
            ->finished()
            ->for($this->year)
            ->has($this->numberedChildren()->withWishes()->count($children), 'children')
            ->create([...$this->town(), ...$this->awkwardDetails($index), 'number' => ++$this->lastHouseholdNumber]);

        // The app has one guardian per household. Any others are people in the household.
        HouseholdMember::factory()
            ->count($guardians - 1)
            ->for($household)
            ->state(new Sequence(
                ['relationship' => 'Father', 'last_name' => $household->guardian_last_name],
                ['relationship' => 'Grandparent'],
                ['relationship' => 'Aunt'],
            ))
            ->create();

        // One in ten has no appointment card, and one in twenty has two.
        PaperForm::factory()
            ->count(match (true) {
                $index % 10 === 9 => 0,
                $index % 20 === 0 => 2,
                default => 1,
            })
            ->for($household)
            ->for($this->staff)
            ->create();

        if ($index % 5 === 0) {
            Note::factory()->for($household)->for($this->staff)->create(['body' => 'Speaks Spanish. A neighbor can translate.']);
        }

        if ($index % 6 === 0) {
            Note::factory()->forChild($household->children()->firstOrFail())->for($this->staff)->create(['body' => 'Allergic to wool.']);
        }
    }

    /**
     * How many children each household has. Always this many in total, mostly 2 to 6 each, with some
     * households of one child and a single very big household.
     *
     * @return list<int>
     */
    private function childrenPerHousehold(int $households, int $children): array
    {
        $counts = array_fill(0, $households, 1);
        $counts[10] = self::MOST_CHILDREN;
        $left = $children - array_sum($counts);

        while ($left > 0) {
            $household = random_int(0, $households - 1);

            // Two households always keep one child.
            if (! in_array($household, [11, 12], true) && $counts[$household] < 8) {
                $counts[$household]++;
                $left--;
            }
        }

        return $counts;
    }

    /**
     * Names and addresses that are hard to fit, and names that are easy to mix up. Every household
     * keeps an address of its own.
     *
     * @return array<string, string>
     */
    private function awkwardDetails(int $index): array
    {
        return match ($index % 25) {
            7 => [
                'guardian_first_name' => 'Maximiliana-Alexandrina',
                'guardian_last_name' => 'Featherstonehaugh-Montgomery de la Cruz',
                'address' => (12000 + $index).' Northwest Old Meadowbrook Plantation Boulevard',
                'address_2' => 'Building 14, Apartment 1203B',
            ],
            // Different households with the same name.
            13 => ['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Garcia'],
            21 => ['guardian_first_name' => 'Zoë', 'guardian_last_name' => 'O\'Núñez-Smith'],
            default => [],
        };
    }

    /** @return array<string, string> */
    private function town(): array
    {
        return fake()->randomElement([
            ['city' => 'Covington', 'state' => 'KY', 'zip' => '41011'],
            ['city' => 'Florence', 'state' => 'KY', 'zip' => '41042'],
            ['city' => 'Newport', 'state' => 'KY', 'zip' => '41071'],
        ]);
    }

    private function printTags(): void
    {
        $households = $this->finishedHouseholds();
        $wishes = Wish::query()
            ->with('child')
            ->forYear($this->year)
            ->readyForTags()
            ->join('children', 'children.id', '=', 'wishes.child_id')
            ->orderBy('children.number')
            ->orderBy('wishes.position')
            ->select('wishes.*')
            ->get();
        $printed = $wishes->take($this->printedShareOf($wishes->count()));
        $locations = $this->year->tagLocations()->get();

        // A child's two tags never go to the same location.
        foreach ([1, 2] as $position) {
            $printed->where('position', $position)
                ->groupBy(fn (Wish $wish) => ($wish->child->number + $position) % $locations->count())
                ->each(fn (Collection $tags, int $location) => Carbon::withTestNow(
                    $this->daysAgo(25 - $position, 10, $location * 5),
                    fn () => PrintRun::start($this->year, $locations[$location], $this->staff, $tags),
                ));
        }

        Carbon::withTestNow($this->daysAgo(24, 13), fn () => PrintRun::startBags(
            $this->year, $this->staff, $households->take($this->printedShareOf($households->count())),
        ));

        // Started by mistake, so its tags still count as not printed.
        Carbon::withTestNow($this->daysAgo(14, 10), fn () => PrintRun::start(
            $this->year, $locations->first(), $this->staff, $wishes->diff($printed)->where('position', 1)->take(6),
        )->cancel());
    }

    /** Gifts come back, and some tags need a reprint. */
    private function returnTags(): void
    {
        $lastReady = $this->finishedHouseholds()[self::READY_BAGS - 1]->number;
        $printed = Wish::query()->with(['child.household', 'printRuns'])->forYear($this->year)->has('printRuns')->orderBy('id')->get();

        [$forReadyBags, $others] = $printed->partition(fn (Wish $wish) => $wish->child->household->number <= $lastReady);

        // Every eighth ready bag gets something else for one wish, because the tag did not come back.
        $substituted = $forReadyBags->filter(fn (Wish $wish) => $wish->child->household->number % 8 === 0)->unique('child.household_id');
        [$back, $out] = $others->shuffle()->partition(fn (Wish $wish, int $index) => $index < $others->count() * 0.6);

        $this->receive($forReadyBags->diff($substituted)->merge($back));

        // A tag without its gift, or one that got lost at the store.
        $out->take(25)->each(fn (Wish $wish) => $this->at(6, fn () => $wish->addStep(TagStepType::NeedsReprint, $wish->printRuns->first(), $this->staff)));
        $out->slice(25, 10)->each(fn (Wish $wish) => $this->at(6, fn () => $wish->requestReprint($this->staff)));

        // Some of those are printed again, and go to another location.
        $this->at(5, fn () => PrintRun::startWithPendingTags($this->year, $this->year->tagLocations()->get()->last(), $this->staff, 12));
    }

    /** Tags for spare gifts, at a few locations. Most of the gifts are back, and are on the table by now. */
    private function addForgottenAngels(): void
    {
        $locations = $this->year->tagLocations()->get();

        $angels = [
            ['gender' => Gender::Girl->value, 'age' => '6 to 8', 'wish' => 'Art set'],
            ['gender' => Gender::Boy->value, 'age' => '3 to 5', 'wish' => 'Toy trucks'],
            ['gender' => null, 'age' => '9 to 12', 'wish' => 'Board game'],
            ['gender' => null, 'age' => 'under 1', 'wish' => 'Stuffed animal'],
        ];

        foreach ($angels as $index => $details) {
            $run = Carbon::withTestNow($this->daysAgo(12, 10, $index * 5), fn () => PrintRun::startForgottenAngels(
                $this->year, $locations[$index % 3], $this->staff, $details, copies: 6,
            ));

            $run->forgottenAngel->tags->take(4)->each(fn (ForgottenAngelTag $tag, int $copy) => $this->at(4 + $copy, fn () => $tag->receive($this->staff)));
        }
    }

    /**
     * Saved all at once, because there are thousands. For a single tag, the app uses Wish::addStep().
     *
     * @param  Collection<int, Wish>  $wishes
     */
    private function receive(Collection $wishes): void
    {
        $wishes
            ->map(function (Wish $wish) {
                $time = $this->daysAgo(random_int(4, 18), random_int(9, 16), random_int(0, 59));

                return [
                    'wish_id' => $wish->id,
                    'print_run_id' => $wish->printRuns->first()->id,
                    'step' => TagStepType::Received->value,
                    'user_id' => $this->staff->id,
                    'created_at' => $time,
                    'updated_at' => $time,
                ];
            })
            ->sortBy('created_at')
            ->chunk(500)
            ->each(fn ($steps) => TagStep::query()->insert($steps->values()->all()));
    }

    /** Some households called with other sizes, wishes or phone numbers. Printed tags then no longer match. */
    private function changeHouseholds(): void
    {
        // The notes of what changed say who did it.
        Auth::setUser($this->staff);

        $wishes = Wish::query()->with('child.household')->forYear($this->year)->notReturned()->get()
            ->filter(fn (Wish $wish) => $wish->child->household->number > self::READY_BAGS)
            ->unique('child.household_id')
            ->take(10);

        foreach ($wishes->values() as $index => $wish) {
            $this->at(4, fn () => HouseholdChanges::record($wish->child->household, fn () => $index % 2 === 0
                ? $wish->child->update(['shirt_size' => 'Adult S'])
                : $wish->update(['description' => 'Glow night light'])));
        }

        $this->finishedHouseholds()->where('number', '>', self::READY_BAGS)->nth(20)
            ->each(fn (Household $household) => $this->at(4, fn () => HouseholdChanges::record(
                $household, fn () => $household->update(['phone' => fake()->numerify('(555)555-01##')]),
            )));

        Auth::forgetUser();
    }

    /** Staff scanned the tags that nobody took. Four locations are finished, and they are busy with the fifth. The first one's tags moved. */
    private function collectLeftoverTags(): void
    {
        $locations = $this->year->tagLocations()->get();

        foreach ($locations->take(5) as $index => $location) {
            $out = Wish::query()->with(['printRuns', 'steps'])->forYear($this->year)->stillOutAt($location)->orderBy('id')->get();

            // Each location has its own share of leftover tags, or the chart would be all the same.
            $leftOver = $out->take(intdiv($out->count() * ($index + 1), 6));

            Carbon::withTestNow($this->daysAgo(2, 9 + $index), fn () => $leftOver->each(fn (Wish $wish) => $index === 0
                ? $wish->moveCopy($wish->printRuns->first(), $locations[6], $this->staff)
                : $wish->addStep(TagStepType::NotTaken, $wish->printRuns->first(), $this->staff)));

            ForgottenAngelTag::query()
                ->stillOut()
                ->whereRelation('forgottenAngel.printRun', 'location_id', $location->id)
                ->limit(1)
                ->get()
                ->each(fn (ForgottenAngelTag $tag) => $this->at(2, fn () => $index === 0 ? $tag->move($locations[6], $this->staff) : $tag->markNotTaken($this->staff)));

            if ($index < 4) {
                Carbon::withTestNow($this->daysAgo(2, 17), fn () => $this->year->finishLocation($location, $this->staff));
            }
        }
    }

    private function fillBags(): void
    {
        // The household that is up next, so that there is an alert about its bag.
        $notReady = $this->pickupGroups()['calledUp']->take(-1);

        $this->finishedHouseholds()->take(self::READY_BAGS)->diff($notReady)->values()->each(fn (Household $household, int $index) => Carbon::withTestNow(
            $this->daysAgo(3 - intdiv($index * 3, self::READY_BAGS), 9 + $index % 8, $index % 60),
            function () use ($household, $index) {
                $household->markBagReady($this->staff, $household->missingWishes()->modelKeys());

                foreach ($this->itemsFor($index) as $item) {
                    $household->changePickupItem($item, 1);
                }
            },
        ));
    }

    /**
     * What a household gets besides its first bag. Most get nothing else, and one in 40 gets everything.
     *
     * @return list<PickupItem>
     */
    private function itemsFor(int $index): array
    {
        return match (true) {
            $index % 40 === 5 => [PickupItem::Bag, PickupItem::Bike, PickupItem::Bike, PickupItem::Scooter, PickupItem::LargeBox],
            $index % 10 === 1 => [PickupItem::Bag, PickupItem::Bike],
            $index % 10 === 4 => [PickupItem::Bag],
            $index % 10 === 6 => [PickupItem::Scooter],
            $index % 10 === 8 => [PickupItem::Bag, PickupItem::Bag, PickupItem::LargeBox],
            default => [],
        };
    }

    /** Households at every stage of the pickup day. */
    private function runPickupDay(): void
    {
        $groups = $this->pickupGroups();
        $signature = 'data:image/png;base64,'.base64_encode(file_get_contents(__DIR__.'/demo-signature.png'));

        foreach ($groups['pickedUp'] as $household) {
            $arrived = $household->pickup_at->copy()->addMinutes(random_int(-10, 3));

            $this->today($arrived, fn () => $household->checkIn($this->staff));
            $this->today($arrived->copy()->addMinutes(5), fn () => $household->callUp($this->staff));
            $this->today($arrived->copy()->addMinutes(7), fn () => $household->checkPickupId($this->staff));
            $this->today($arrived->copy()->addMinutes(11), fn () => $household->markPickedUp($this->staff, fake()->numerify('####'), $signature));
        }

        foreach ($groups['calledUp']->values() as $index => $household) {
            $this->today($this->now->copy()->subMinutes(15), fn () => $household->checkIn($this->staff));

            $this->today($this->now->copy()->subMinutes(5 - $index * 3), function () use ($household, $index) {
                $household->callUp($this->staff);

                if (! $household->isBagReady()) {
                    Alert::calledUpWithoutBag($household);
                }

                // The first one is at the gift card spot by now. The other one is up next.
                if ($index === 0) {
                    $household->checkPickupId($this->staff);
                }
            });
        }

        foreach ($groups['waiting']->values() as $index => $household) {
            $this->today($this->now->copy()->subMinutes(10 - $index % 10), fn () => $household->checkIn($this->staff));
        }
    }

    /**
     * Who is where today. Everybody else did not arrive yet.
     *
     * @return array{pickedUp: Collection<int, Household>, calledUp: Collection<int, Household>, waiting: Collection<int, Household>}
     */
    private function pickupGroups(): array
    {
        $today = $this->year->households()
            ->whereBetween('pickup_at', [$this->now->copy()->startOfDay(), $this->now->copy()->endOfDay()])
            ->orderBy('number')
            ->get();

        // Appointments of the last 20 minutes are still being handled. Around midnight there are few or none earlier.
        $done = $today->where('pickup_at', '<', $this->now->copy()->subMinutes(20))->count();
        $done = max(20, min($done, $today->count() - 40));

        // One in twenty did not come at its time. The last three of those just arrived.
        [$missed, $pickedUp] = $today->take($done)->partition(fn (Household $household) => $household->number % 20 === 0);

        return [
            'pickedUp' => $pickedUp,
            'calledUp' => $today->slice($done, 2),
            // On time, too late, and far too early.
            'waiting' => $today->slice($done + 2, 14)->merge($missed->take(-3))->merge($today->slice($done + 30, 3)),
        ];
    }

    /** @return Collection<int, Household> */
    private function finishedHouseholds(): Collection
    {
        return $this->year->households()->whereNotNull('completed_at')->orderBy('number')->get();
    }

    private function printedShareOf(int $count): int
    {
        return (int) round($count * self::PRINTED);
    }

    private function daysAgo(int $days, int $hour = 0, int $minute = 0): Carbon
    {
        return $this->now->copy()->subDays($days)->setTime($hour, $minute);
    }

    private function at(int $daysAgo, Closure $do): mixed
    {
        return Carbon::withTestNow($this->daysAgo($daysAgo, random_int(9, 16), random_int(0, 59)), $do);
    }

    /** Do something at a time today that already passed, also when it is only just past midnight. */
    private function today(Carbon $time, Closure $do): mixed
    {
        return Carbon::withTestNow($time->max($this->now->copy()->startOfDay())->min($this->now), $do);
    }
}
