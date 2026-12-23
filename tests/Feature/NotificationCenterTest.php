<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Filament\Pages\CheckIn;
use App\Filament\Resources\Households\Pages\CreateHousehold;
use App\Filament\Resources\Households\Pages\ListHouseholds;
use App\Filament\Resources\ProgramYears\Pages\EditProgramYear;
use App\Models\Household;
use App\Models\Location;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Livewire\DatabaseNotifications;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        // As on the server, where nothing works through the queue.
        config(['queue.default' => 'database']);

        $this->travelTo('2027-12-18 09:00');
        $this->staff = User::factory()->create()->assignRole('Staff');
        $this->actingAs($this->staff);

        $this->year = ProgramYear::factory()->create(['year' => 2027, 'appointment_minutes' => 5]);
        $this->year->pickupDays()->create(['date' => '2027-12-18', 'opens_at' => '09:00', 'closes_at' => '12:00']);
        $this->year->locations()->attach(Location::factory()->create());
        $this->year->makeCurrent();
    }

    private function household(string $pickupAt = '2027-12-18 09:00'): Household
    {
        $household = Household::factory()->for($this->year)->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example']);
        $household->forceFill(['pickup_at' => $pickupAt, 'completed_at' => '2027-11-05 10:00'])->save();

        return $household;
    }

    private function userWith(Permission ...$permissions): User
    {
        $role = Role::create(['name' => fake()->unique()->word()])->syncPermissions($permissions);

        return User::factory()->create()->assignRole($role);
    }

    /** @return array<string> */
    private function titles(User $user): array
    {
        return $user->notifications()->get()->pluck('data.title')->all();
    }

    public function test_the_bell_is_on_every_page(): void
    {
        $this->get('/')->assertOk()->assertSeeLivewire(DatabaseNotifications::class);
    }

    public function test_calling_up_a_household_whose_bag_is_not_ready_alerts_the_people_who_fill_bags(): void
    {
        $bags = $this->userWith(Permission::MarkBagsReady);
        $pickup = $this->userWith(Permission::RunPickup);
        $gone = $this->userWith(Permission::MarkBagsReady);
        $gone->update(['is_active' => false]);

        $household = $this->household();
        $child = $household->children()->create(['first_name' => 'Ana', 'last_name' => 'Example']);
        $child->wishes()->create(['position' => 1, 'description' => 'Art set']);
        $household->checkIn($this->staff);

        // A second call of the same household calls nobody, so it sends nothing either.
        Livewire::test(CheckIn::class)->call('callNext', $household->id)->call('callNext', $household->id);

        $title = "Household {$household->full_number} was called up, but its bag isn't ready";
        $this->assertSame([$title], $this->titles($bags));
        $this->assertSame([$title], $this->titles($this->staff));
        $this->assertSame([], $this->titles($pickup));
        $this->assertSame([], $this->titles($gone));

        $this->actingAs($bags);
        Livewire::test(DatabaseNotifications::class)->set('isOpen', true)
            ->assertSee($title)
            ->assertSee('One gift is missing.')
            ->assertSeeHtml('href="/bag-ready"')
            ->assertDontSee('Maria');
        $this->assertSame(1, $bags->unreadNotifications()->count());
    }

    public function test_a_household_whose_bag_is_ready_causes_no_alert(): void
    {
        $household = $this->household();
        $household->checkIn($this->staff);
        $household->markBagReady($this->staff);

        Livewire::test(CheckIn::class)->call('callNext', $household->id)->assertSet('result.title', 'Called up');

        $this->assertDatabaseEmpty('notifications');
    }

    public function test_running_out_of_pickup_times_alerts_the_people_who_can_add_hours(): void
    {
        $planner = $this->userWith(Permission::ManageProgramYears);
        $administrator = User::factory()->create()->assignRole(Role::ADMINISTRATOR);
        $this->year->pickupDays()->delete();

        $register = function (string $name) {
            Livewire::test(CreateHousehold::class)
                ->fillForm([
                    'guardian_first_name' => $name, 'guardian_last_name' => 'Example', 'guardian_relationship' => 'Mother', 'guardian_birthday' => '1990-02-03',
                    'address' => "1 {$name} Street", 'city' => 'Springfield', 'state' => 'il', 'zip' => '62701', 'phone' => '(555)555-0100', 'id_checked' => true,
                    'children' => [[
                        'first_name' => 'Ana', 'last_name' => 'Example', 'birthday' => '2021-05-01', 'gender' => 'girl',
                        'shirt_size' => '6', 'pants_size' => '6X', 'shoe_size' => '12',
                        'wishes' => [['description' => 'Art set'], ['description' => 'Soccer ball']],
                    ]],
                ])
                ->call('finish')
                ->assertHasNoFormErrors()
                ->assertNotified('There are no open pickup times left');

            return "There was no pickup time left for household {$this->year->households()->latest('id')->first()->full_number}";
        };

        $first = $register('Maria');
        $this->assertSame([$first], $this->titles($planner));
        // The person at the interview had the popup, which is kept. This level can't add hours.
        $this->assertSame(['There are no open pickup times left'], $this->titles($this->staff));

        // Someone who can add hours isn't told the same thing twice.
        $this->actingAs($administrator);
        $register('Rosa');
        $this->assertEqualsCanonicalizing([$first, 'There are no open pickup times left'], $this->titles($administrator));
    }

    public function test_changing_the_pickup_hours_alerts_about_households_that_need_a_new_time(): void
    {
        $planner = $this->userWith(Permission::ManageProgramYears, Permission::ViewProgramYears);
        $moved = $this->household('2027-12-18 09:00');
        $this->household('2027-12-18 11:00');
        $this->actingAs($planner);

        $save = function (string $opensAt) {
            $page = Livewire::test(EditProgramYear::class, ['record' => $this->year->id]);
            $page->set('data.pickupDays.'.array_key_first($page->get('data.pickupDays')).'.opens_at', $opensAt)
                ->call('save')
                ->assertHasNoFormErrors();
        };

        // Earlier hours still have both times in them.
        $save('08:30');
        $this->assertDatabaseEmpty('notifications');

        $save('10:00');
        $this->assertSame(['One household needs a new pickup time'], $this->titles($this->staff));
        $this->assertSame([], $this->titles($planner));

        // Nothing is new for that household, so it is not announced again.
        $save('10:30');
        $this->assertCount(1, $this->titles($this->staff));

        // The button opens the list with only that household.
        $this->actingAs($this->staff);
        $url = $this->staff->notifications()->sole()->data['actions'][0]['url'];
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringStartsWith('/households?', $url);
        Livewire::withQueryParams($query)->test(ListHouseholds::class)->assertCanSeeTableRecords([$moved])->assertCountTableRecords(1);
    }

    public function test_popups_that_report_a_problem_are_kept_as_read(): void
    {
        Notification::make()->success()->title('Saved')->send();
        Notification::make()->title('Nothing changed')->send();
        Notification::make()->warning()->title('A warning')->send();
        Notification::make()->danger()->title('An error')->body('What went wrong')->send();

        Notification::assertNotified('An error');
        $this->assertEqualsCanonicalizing(['A warning', 'An error'], $this->titles($this->staff));
        $this->assertSame(0, $this->staff->unreadNotifications()->count());

        Livewire::test(DatabaseNotifications::class)->set('isOpen', true)->assertSee('An error')->assertSee('What went wrong')->assertDontSee('Nothing changed');

        $this->actingAs(User::factory()->create()->assignRole('Staff'));
        Livewire::test(DatabaseNotifications::class)->set('isOpen', true)->assertDontSee('An error');
    }

    public function test_a_popup_before_logging_in_is_not_kept(): void
    {
        auth()->logout();

        Notification::make()->danger()->title('Too many attempts')->send();

        Notification::assertNotified('Too many attempts');
        $this->assertDatabaseEmpty('notifications');
    }
}
