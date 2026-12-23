<?php

namespace Tests\Feature;

use App\Filament\Resources\ProgramYears\Pages\CreateProgramYear;
use App\Filament\Resources\ProgramYears\Pages\EditProgramYear;
use App\Filament\Resources\ProgramYears\Pages\ListProgramYears;
use App\Models\Location;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Repeater;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProgramYearTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Repeater::fake();
        $this->actingAs(User::factory()->create()->assignRole(Role::ADMINISTRATOR));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function answers(array $changes = []): array
    {
        return [
            'year' => 2027,
            'registration_opens_on' => '2027-11-01',
            'registration_closes_on' => '2027-11-20',
            'return_deadline' => '2027-12-10',
            'pickupDays' => [
                ['date' => '2027-12-18', 'opens_at' => '09:00', 'closes_at' => '12:00'],
                ['date' => '2027-12-18', 'opens_at' => '13:00', 'closes_at' => '17:00'],
            ],
            ...$changes,
        ];
    }

    public function test_the_setup_saves_everything_and_becomes_the_current_year(): void
    {
        $lastYear = ProgramYear::factory()->create(['year' => 2026]);
        $lastYear->makeCurrent();
        $locations = Location::factory()->count(2)->create();

        Livewire::test(CreateProgramYear::class)
            ->assertFormSet(['appointment_minutes' => 5, 'households_per_appointment' => 5])
            ->fillForm($this->answers(['locations' => $locations->modelKeys(), 'households_per_appointment' => 8]))
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect('/program-years');

        $year = ProgramYear::firstWhere('year', 2027);
        $this->assertSame('2027-12-10', $year->return_deadline->toDateString());
        $this->assertCount(2, $year->pickupDays);
        $this->assertSame(5, $year->appointment_minutes);
        $this->assertSame(8, $year->households_per_appointment);
        $this->assertCount(2, $year->locations);
        $this->assertTrue($year->is(ProgramYear::current()));
        $this->assertFalse($lastYear->fresh()->is_current);
    }

    public function test_a_year_can_be_prepared_without_switching_to_it(): void
    {
        $lastYear = ProgramYear::factory()->create(['year' => 2026]);
        $lastYear->makeCurrent();

        Livewire::test(CreateProgramYear::class)
            ->fillForm($this->answers(['locations' => [Location::factory()->create()->id], 'make_current' => false]))
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue($lastYear->is(ProgramYear::current()));

        $newYear = ProgramYear::firstWhere('year', 2027);
        Livewire::test(ListProgramYears::class)->callTableAction('makeCurrent', $newYear);

        $this->assertTrue($newYear->is(ProgramYear::current()));
    }

    public function test_the_setup_starts_from_last_years_active_locations(): void
    {
        [$returning, $closed] = Location::factory()->count(2)->create();
        Location::factory()->create();
        ProgramYear::factory()->create(['year' => 2026])->locations()->attach([$returning->id, $closed->id]);
        $closed->update(['is_active' => false]);

        Livewire::test(CreateProgramYear::class)
            ->assertFormSet(['year' => 2027, 'locations' => [$returning->id]]);
    }

    public function test_impossible_dates_are_refused(): void
    {
        $location = Location::factory()->create();

        Livewire::test(CreateProgramYear::class)
            ->fillForm($this->answers([
                'registration_closes_on' => '2027-10-01',
                'return_deadline' => '2027-10-01',
                'locations' => [$location->id],
            ]))
            ->call('create')
            ->assertHasFormErrors(['registration_closes_on', 'return_deadline']);

        Livewire::test(CreateProgramYear::class)
            ->fillForm($this->answers([
                'pickupDays' => [['date' => '2027-12-01', 'opens_at' => '12:00', 'closes_at' => '09:00']],
                'locations' => [$location->id],
            ]))
            ->call('create')
            ->assertHasFormErrors(['pickupDays.0.date', 'pickupDays.0.closes_at']);

        $this->assertSame(0, ProgramYear::count());
    }

    public function test_a_time_slot_needs_room_for_at_least_one_household(): void
    {
        Livewire::test(CreateProgramYear::class)
            ->fillForm($this->answers([
                'appointment_minutes' => 0,
                'households_per_appointment' => 0,
                'locations' => [Location::factory()->create()->id],
            ]))
            ->call('create')
            ->assertHasFormErrors(['appointment_minutes', 'households_per_appointment']);
    }

    public function test_a_year_can_only_be_set_up_once(): void
    {
        ProgramYear::factory()->create(['year' => 2027]);

        Livewire::test(CreateProgramYear::class)
            ->fillForm($this->answers(['locations' => [Location::factory()->create()->id]]))
            ->call('create')
            ->assertHasFormErrors(['year' => 'unique']);
    }

    public function test_editing_keeps_a_location_that_was_made_inactive_later(): void
    {
        $location = Location::factory()->create();
        $year = ProgramYear::factory()->create(['year' => 2027]);
        $year->pickupDays()->create(['date' => '2027-12-18', 'opens_at' => '09:00', 'closes_at' => '12:00']);
        $year->locations()->attach($location);
        $location->update(['is_active' => false]);

        Livewire::test(EditProgramYear::class, ['record' => $year->id])
            ->fillForm(['return_deadline' => '2027-12-11'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2027-12-11', $year->fresh()->return_deadline->toDateString());
        $this->assertTrue($year->locations()->whereKey($location->id)->exists());
        $this->assertCount(1, $year->pickupDays);
    }

    public function test_the_database_refuses_two_current_years(): void
    {
        ProgramYear::factory()->create()->makeCurrent();

        $this->expectException(UniqueConstraintViolationException::class);

        ProgramYear::factory()->create()->forceFill(['is_current' => true])->save();
    }

    public function test_used_locations_and_years_cannot_be_deleted(): void
    {
        [$used, $unused] = Location::factory()->count(2)->create();
        $year = ProgramYear::factory()->create();
        $year->locations()->attach($used);

        $this->assertFalse(auth()->user()->can('delete', $used));
        $this->assertTrue(auth()->user()->can('delete', $unused));
        $this->assertFalse(auth()->user()->can('delete', $year));
    }

    public function test_the_dashboard_shows_the_current_year(): void
    {
        $this->get('/dashboard')->assertOk()->assertSee('Not set up yet');

        $year = ProgramYear::factory()->create(['year' => 2027, 'return_deadline' => today()->addDays(3)]);
        $year->pickupDays()->create(['date' => today()->addDays(9), 'opens_at' => '09:00', 'closes_at' => '12:00']);
        $year->makeCurrent();

        $this->get('/dashboard')->assertSee('2027 registration opens')->assertSee('In 3 days')->assertSee('In 9 days');
    }

    public function test_the_setup_starts_from_last_years_gift_card_amounts(): void
    {
        $lastYear = ProgramYear::factory()->create(['year' => 2026]);
        $lastYear->giftCardAmounts()->createMany([['people' => 4, 'amount' => 75], ['people' => 1, 'amount' => 25.5]]);

        Livewire::test(CreateProgramYear::class)
            ->fillForm($this->answers(['locations' => [Location::factory()->create()->id]]))
            ->call('create')
            ->assertHasNoFormErrors();

        $year = ProgramYear::firstWhere('year', 2027);
        $this->assertSame([1 => 25.5, 4 => 75.0], $year->giftCardAmounts->pluck('amount', 'people')->all());
        $this->assertSame(25.5, $year->giftCardAmountFor(1));
        $this->assertSame(25.5, $year->giftCardAmountFor(3));
        $this->assertSame(75.0, $year->giftCardAmountFor(4));
        $this->assertSame(75.0, $year->giftCardAmountFor(12));
    }

    public function test_every_household_size_gets_one_gift_card_amount(): void
    {
        $year = ProgramYear::factory()->create(['year' => 2027]);
        $year->pickupDays()->create(['date' => '2027-12-18', 'opens_at' => '09:00', 'closes_at' => '12:00']);
        $year->locations()->attach(Location::factory()->create());

        $page = Livewire::test(EditProgramYear::class, ['record' => $year->id]);

        $page->fillForm(['giftCardAmounts' => [['people' => 2, 'amount' => 50]]])
            ->call('save')
            ->assertHasFormErrors(['giftCardAmounts']);

        $page->fillForm(['giftCardAmounts' => [['people' => 1, 'amount' => 25], ['people' => 1, 'amount' => 50]]])
            ->call('save')
            ->assertHasFormErrors(['giftCardAmounts.0.people']);

        $page->fillForm(['giftCardAmounts' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($year->fresh()->giftCardAmountFor(3));
    }
}
