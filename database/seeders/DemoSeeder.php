<?php

namespace Database\Seeders;

use App\Enums\NoteType;
use App\Enums\TagStepType;
use App\Models\Child;
use App\Models\Family;
use App\Models\HouseholdMember;
use App\Models\Location;
use App\Models\Note;
use App\Models\PaperForm;
use App\Models\PickupDay;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use App\Models\Wish;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fills an empty site with made-up families, tags and gifts, to try things out.
 *
 * Nothing runs this by itself, and it refuses when the site has anything in it. See the README.
 *
 * The dates are counted from today: registration is still open, some tags are printed, and some
 * gifts are back, and a few bags are ready. There is also a finished program from the year before.
 */
class DemoSeeder extends Seeder
{
    private const FAMILIES = 60;

    private const FAMILIES_LAST_YEAR = 15;

    private const READY_BAGS = 9;

    private User $staff;

    public function run(): void
    {
        if (User::query()->exists() || ProgramYear::query()->exists() || Location::query()->exists()) {
            $this->command?->error('This site already has data in it, so no demo data was added.');

            return;
        }

        $this->call(RolesAndPermissionsSeeder::class);

        // Not a fixed password: a demo site can be on the internet too.
        $password = Str::password(12, symbols: false);

        DB::transaction(function () use ($password) {
            $this->addAccounts($password);
            $locations = $this->addLocations();
            $this->addLastYear($locations);
            $this->addThisYear($locations);
        });

        $this->command?->info('Demo data added. Log in as admin@example.com, staff@example.com or volunteer@example.com.');
        $this->command?->info("The password for all three is {$password}");
    }

    private function addAccounts(string $password): void
    {
        $accounts = [
            'admin' => ['Alex Admin', Role::ADMINISTRATOR],
            'staff' => ['Sam Staff', 'Staff'],
            'volunteer' => ['Val Volunteer', 'Volunteer'],
        ];

        foreach ($accounts as $email => [$name, $role]) {
            $user = User::factory()->create(['name' => $name, 'email' => "{$email}@example.com", 'password' => $password]);
            $user->assignRole($role);
        }

        $this->staff = User::query()->where('email', 'staff@example.com')->sole();
    }

    /** @return Collection<int, Location> the ones that take part */
    private function addLocations(): Collection
    {
        Location::factory()->create(['name' => 'Closed Corner Store', 'is_active' => false]);

        return collect(['Center Mall', 'First Street Bank', 'Hilltop Grocery', 'Main Street Hardware', 'Riverside Pharmacy'])
            ->map(fn (string $name) => Location::factory()->create(['name' => $name]))
            ->push(Location::factory()->create(['name' => 'Program Office', 'displays_tags' => false]));
    }

    /** @param  Collection<int, Location>  $locations */
    private function addLastYear(Collection $locations): void
    {
        $today = today()->subYear();
        $year = $this->addYear($today, $locations);

        Carbon::withTestNow($today->copy()->subWeeks(2), fn () => $this->addFamilies($year, self::FAMILIES_LAST_YEAR));

        Carbon::withTestNow($today->copy()->subWeek(), function () use ($year) {
            PrintRun::startWithNewBags($year, $this->staff);
            $this->printTags($year, 10);
        });

        Carbon::withTestNow($today, function () use ($year) {
            $this->printedTags($year)->each(fn (Wish $wish) => $wish->addStep(TagStepType::Received, $wish->printRuns->first(), $this->staff));

            // Something else was put in the bags for the tags that were never printed.
            $year->families->each(fn (Family $family) => $family->markBagReady($this->staff, $family->missingWishes()->modelKeys()));
        });
    }

    /** @param  Collection<int, Location>  $locations */
    private function addThisYear(Collection $locations): void
    {
        $year = $this->addYear(today(), $locations);
        $year->makeCurrent();

        $before = intdiv(self::FAMILIES * 3, 4);

        // Most families registered before the tags were printed, a few each day.
        foreach (range(1, $before) as $index) {
            $day = today()->subDays(28 - intdiv($index * 14, $before))->setTime(9 + $index % 8, 15);
            Carbon::withTestNow($day, fn () => $this->addFamilies($year, 1));
        }

        Carbon::withTestNow(today()->subDays(12)->setTime(10, 0), function () use ($year) {
            PrintRun::startWithNewBags($year, $this->staff);
            $this->printTags($year, 40);
        });

        // A run that was started by mistake. Its tags are waiting to be printed again.
        Carbon::withTestNow(today()->subDays(11)->setTime(10, 0), fn () => PrintRun::startWithPendingTags(
            $year, $year->tagLocations()->firstOrFail(), $this->staff, 6,
        )?->cancel());

        // The gifts that are back: about a fifth, and a few tags without a gift.
        $printed = $this->printedTags($year)->shuffle();
        [$received, $rest] = $printed->partition(fn (Wish $wish, int $index) => $index < intdiv($printed->count(), 5));

        $received->each(fn (Wish $wish) => $this->scan($wish, TagStepType::Received, daysAgo: fake()->numberBetween(4, 9)));
        $rest->take(8)->each(fn (Wish $wish) => $this->scan($wish, TagStepType::NeedsReprint, daysAgo: 4));

        // Some of those tags are printed again, and go to another location.
        Carbon::withTestNow(today()->subDays(3)->setTime(10, 0), fn () => PrintRun::startWithPendingTags(
            $year, $year->tagLocations()->get()->last(), $this->staff, 4,
        ));

        Carbon::withTestNow(today()->subDays(2)->setTime(14, 0), fn () => $this->fillBags($year));

        // The families that came in after the tags were printed, and interviews that are not finished.
        Carbon::withTestNow(today()->subDay()->setTime(11, 0), function () use ($year, $before) {
            $this->addFamilies($year, self::FAMILIES - $before);

            Family::factory()->count(4)->for($year)->has(Child::factory(), 'children')->create($this->town());
        });

        // Appointment cards for the next families.
        PaperForm::factory()->count(10)->for($this->staff)->create(['batch' => (string) Str::ulid()]);
    }

    /** @param  Collection<int, Location>  $locations */
    private function addYear(Carbon $today, Collection $locations): ProgramYear
    {
        $year = ProgramYear::factory()
            ->hasAttached($locations)
            ->has(PickupDay::factory()->state(['date' => $today->copy()->addWeeks(3)]))
            ->create([
                'year' => $today->year,
                'registration_opens_on' => $today->copy()->subWeeks(4),
                'registration_closes_on' => $today->copy()->addWeek(),
                'return_deadline' => $today->copy()->addWeeks(2),
            ]);

        // Read it again, for the starting values that the database fills in.
        return $year->refresh();
    }

    /** Finished registrations: children with their wishes, other people at home, a card, and now and then a note. */
    private function addFamilies(ProgramYear $year, int $count): void
    {
        foreach (range(1, $count) as $ignored) {
            $family = Family::factory()
                ->finished()
                ->for($year)
                ->has(Child::factory()->withWishes()->count(fake()->numberBetween(1, 5)), 'children')
                ->has(HouseholdMember::factory()->count(fake()->numberBetween(0, 2)))
                ->has(PaperForm::factory()->for($this->staff))
                ->create($this->town());

            if (fake()->boolean(20)) {
                Note::factory()->for($family)->for($this->staff)->create(['body' => 'Speaks Spanish. A neighbor can translate.']);
            }

            if (fake()->boolean(20)) {
                Note::factory()->forChild($family->children()->firstOrFail())->for($this->staff)->create(['body' => 'Allergic to wool.']);
            }

            if (fake()->boolean(10)) {
                Note::factory()->for($family)->for($this->staff)->create([
                    'type' => NoteType::Change,
                    'body' => "Phone number: \"(555)555-0199\" changed to \"{$family->phone}\"",
                ]);
            }
        }
    }

    /**
     * Everyone lives in the same town.
     *
     * @return array<string, string>
     */
    private function town(): array
    {
        return ['city' => 'Springfield', 'state' => 'IL', 'zip' => '62701'];
    }

    /** Print up to this many tags for every location that puts tags out. */
    private function printTags(ProgramYear $year, int $perLocation): void
    {
        $year->tagLocations()->get()
            ->each(fn (Location $location) => PrintRun::startWithPendingTags($year, $location, $this->staff, $perLocation));
    }

    /** The first families' bags are ready. In some of them, something else was put in for one wish. */
    private function fillBags(ProgramYear $year): void
    {
        $year->families()->orderBy('number')->take(self::READY_BAGS)->get()->each(function (Family $family, int $index) {
            $wishes = $family->missingWishes()->toBase();

            // Every third bag misses its last gift.
            $wishes->take($index % 3 === 2 ? $wishes->count() - 1 : $wishes->count())
                ->filter(fn (Wish $wish) => $wish->printRuns->isNotEmpty())
                ->each(fn (Wish $wish) => $wish->addStep(TagStepType::Received, $wish->printRuns->first(), $this->staff));

            $family->markBagReady($this->staff, $family->missingWishes()->modelKeys());
        });
    }

    /** @return Collection<int, Wish> */
    private function printedTags(ProgramYear $year): Collection
    {
        return Wish::query()->with('printRuns')->forYear($year)->has('printRuns')->get()->toBase();
    }

    private function scan(Wish $wish, TagStepType $step, int $daysAgo): void
    {
        Carbon::withTestNow(
            today()->subDays($daysAgo)->setTime(fake()->numberBetween(9, 16), fake()->numberBetween(0, 59)),
            fn () => $wish->addStep($step, $wish->printRuns->first(), $this->staff),
        );
    }
}
