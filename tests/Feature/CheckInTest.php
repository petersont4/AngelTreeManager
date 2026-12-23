<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Filament\Pages\CheckIn;
use App\Models\Household;
use App\Models\PaperForm;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CheckInTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = User::factory()->create(['name' => 'Sam Staff'])->assignRole('Staff');
        $this->actingAs($this->staff);

        $this->year = ProgramYear::factory()->create(['year' => 2027, 'appointment_minutes' => 5]);
        $this->year->makeCurrent();
    }

    private function household(string $pickupAt, array $answers = []): Household
    {
        $household = Household::factory()->for($this->year)->create($answers);
        $household->forceFill(['pickup_at' => $pickupAt, 'completed_at' => '2027-11-05 10:00'])->save();

        return $household;
    }

    private function checkInAt(string $time, Household $household): void
    {
        $this->travelTo("2027-12-18 {$time}");

        $this->assertTrue($household->checkIn($this->staff));
    }

    public function test_checking_in_saves_the_time_and_who_did_it_once(): void
    {
        $household = $this->household('2027-12-18 09:00');
        $this->checkInAt('08:55', $household);

        $this->travelTo('2027-12-18 09:30');
        $this->assertFalse($household->checkIn(User::factory()->create()));

        $household->refresh();
        $this->assertSame('08:55', $household->checked_in_at->format('H:i'));
        $this->assertTrue($household->checkedInBy->is($this->staff));
        $this->assertFalse($household->arrived_late);
    }

    public function test_a_household_is_late_once_its_own_time_slot_is_over(): void
    {
        [$onTime, $late] = [$this->household('2027-12-18 09:00'), $this->household('2027-12-18 09:00')];

        $this->checkInAt('09:04:59', $onTime);
        $this->checkInAt('09:05', $late);

        $this->assertFalse($onTime->arrived_late);
        $this->assertTrue($late->arrived_late);
    }

    public function test_households_wait_by_appointment_then_number_whatever_order_they_arrive_in(): void
    {
        [$first, $second, $third] = [
            $this->household('2027-12-18 09:00'), $this->household('2027-12-18 09:00'), $this->household('2027-12-18 09:05'),
        ];

        $this->checkInAt('08:40', $third);
        $this->checkInAt('08:45', $second);
        $this->checkInAt('08:50', $first);

        $this->assertSame([1, 2, 3], Household::query()->waiting()->pluck('number')->all());
    }

    public function test_late_households_wait_until_appointments_are_caught_up(): void
    {
        $lateSecond = $this->household('2027-12-18 09:05');
        $lateFirst = $this->household('2027-12-18 09:00');
        $due = $this->household('2027-12-18 09:25');
        $early = $this->household('2027-12-18 09:35');

        $this->checkInAt('09:20', $lateSecond);
        $this->checkInAt('09:21', $lateFirst);
        $this->checkInAt('09:22', $due);
        $this->checkInAt('09:23', $early);

        $this->travelTo('2027-12-18 09:30');
        $waiting = fn () => Household::query()->waiting()->pluck('id')->all();
        $this->assertSame([$due->id, $lateFirst->id, $lateSecond->id, $early->id], $waiting());

        // Once its time comes, the early household goes before the late ones.
        $this->travelTo('2027-12-18 09:35');
        $this->assertSame([$due->id, $early->id, $lateFirst->id, $lateSecond->id], $waiting());
    }

    public function test_the_waiting_list_is_for_today_and_the_current_year(): void
    {
        $household = $this->household('2027-12-18 09:00');
        $this->checkInAt('09:00', $household);
        $this->assertCount(1, Household::query()->waiting()->get());

        $this->travelTo('2027-12-19 09:00');
        $this->assertCount(0, Household::query()->waiting()->get());
        $this->assertFalse($household->isCheckedIn());

        // It can come back the next day, and is late then.
        $this->assertTrue($household->checkIn($this->staff));
        $this->assertTrue($household->arrived_late);

        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();
        $this->assertCount(0, Household::query()->waiting()->get());
    }

    public function test_a_check_in_can_be_undone(): void
    {
        $household = $this->household('2027-12-18 09:00');
        $this->checkInAt('09:10', $household);

        $household->undoCheckIn();

        $this->assertCount(0, Household::query()->waiting()->get());
        $this->assertNull($household->refresh()->checked_in_by);
        $this->assertFalse($household->arrived_late);
    }

    private function cardFor(?Household $household): string
    {
        $card = PaperForm::query()->firstWhere('batch', PaperForm::createBatch(1));

        if ($household !== null) {
            $card->giveTo($household);
        }

        return $card->code;
    }

    public function test_scanning_a_card_checks_the_household_in(): void
    {
        $this->travelTo('2027-12-18 08:55');
        $household = $this->household('2027-12-18 09:00', ['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example']);

        // A household can have several cards, and any of them works.
        $this->cardFor($household);

        Livewire::test(CheckIn::class)
            ->assertSee('Nobody is waiting')
            ->call('scan', $this->cardFor($household))
            ->assertSet('result.title', 'Checked in')
            ->assertSet('result.household.number', '27001')
            ->assertSet('result.household.name', 'Maria Example')
            ->assertSet('result.household.appointment', '9:00 AM')
            ->assertCanSeeTableRecords([$household])
            ->assertSee('Sam Staff');

        $this->assertTrue($household->refresh()->isCheckedIn());
    }

    public function test_staff_are_told_when_the_bag_is_not_ready(): void
    {
        $this->travelTo('2027-12-18 08:55');
        $code = $this->cardFor($household = $this->household('2027-12-18 09:00'));

        // It does not keep the household from being checked in.
        $page = Livewire::test(CheckIn::class)
            ->call('scan', $code)
            ->assertSet('result.title', 'Checked in')
            ->assertSet('result.household.isBagReady', false);

        $this->assertTrue($household->refresh()->markBagReady($this->staff));

        $page->call('scan', $code)
            ->assertSet('result.title', 'Already checked in')
            ->assertSet('result.household.isBagReady', true);
    }

    public function test_the_code_can_be_typed_in_any_way(): void
    {
        $this->travelTo('2027-12-18 08:55');
        $household = $this->household('2027-12-18 09:00');
        $code = $this->cardFor($household);

        Livewire::test(CheckIn::class)
            ->set('typed', strtolower(' '.implode('-', str_split($code, 4))))
            ->call('submitTyped')
            ->assertSet('result.title', 'Checked in')
            ->assertSet('typed', '');
    }

    public function test_scanning_a_household_again_keeps_its_place(): void
    {
        $household = $this->household('2027-12-18 09:00');
        $code = $this->cardFor($household);
        $this->checkInAt('08:50', $household);

        $this->travelTo('2027-12-18 09:20');
        Livewire::test(CheckIn::class)
            ->call('scan', $code)
            ->assertSet('result.title', 'Already checked in')
            ->assertSet('result.body', 'This household arrived at 8:50 AM and keeps its place.');

        $this->assertSame('08:50', $household->refresh()->checked_in_at->format('H:i'));
        $this->assertFalse($household->arrived_late);
    }

    public function test_other_codes_are_explained_and_nobody_is_checked_in(): void
    {
        $this->travelTo('2027-12-18 09:00');

        $lastYear = ProgramYear::factory()->create(['year' => 2026]);
        $old = Household::factory()->for($lastYear)->create();
        $old->forceFill(['pickup_at' => '2026-12-18 09:00', 'completed_at' => now()])->save();

        $unfinished = Household::factory()->for($this->year)->create();

        Livewire::test(CheckIn::class)
            ->call('scan', $this->cardFor(null))->assertSet('result.title', 'That card was never linked to a household')
            ->call('scan', $this->cardFor($old))->assertSet('result.title', 'That card is from 2026')
            ->call('scan', 'BAGK7QM4XWP')->assertSet('result.title', 'That is a bag tag')
            ->call('scan', 'https://example.org')->assertSet('result.title', 'That is not an appointment card')
            ->call('scan', $this->cardFor($unfinished))->assertSet('result.color', 'danger');

        $this->assertSame(0, Household::query()->whereNotNull('checked_in_at')->count());
    }

    public function test_a_household_on_the_wrong_day_is_pointed_out_first(): void
    {
        $this->travelTo('2027-12-18 09:00');
        $household = $this->household('2027-12-19 09:00');

        $page = Livewire::test(CheckIn::class)
            ->call('scan', $this->cardFor($household))
            ->assertSet('result.title', 'This appointment is on a different day')
            ->assertSet('result.household.appointment', 'Sunday, December 19 at 9:00 AM');
        $this->assertFalse($household->refresh()->isCheckedIn());

        $page->call('checkInHousehold', $household->id, true)->assertSet('result.title', 'Checked in');
        $this->assertTrue($household->refresh()->isCheckedIn());
    }

    public function test_a_household_without_its_card_is_found_by_name_or_number(): void
    {
        $this->travelTo('2027-12-18 09:00');
        $household = $this->household('2027-12-18 09:00', ['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example']);
        $other = $this->household('2027-12-18 09:00', ['guardian_first_name' => 'Pat', 'guardian_last_name' => 'Tester']);
        $lastYear = Household::factory()->for(ProgramYear::factory()->create(['year' => 2026]))
            ->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Earlier']);
        $lastYear->forceFill(['pickup_at' => '2026-12-18 09:00', 'completed_at' => now()])->save();

        $page = Livewire::test(CheckIn::class)->set('typed', 'maria')->call('submitTyped')
            ->assertSee('27001, Maria Example')
            ->assertDontSee('Maria Earlier')
            ->assertDontSee('Pat Tester');
        $this->assertFalse($household->refresh()->isCheckedIn());

        $page->set('typed', '27002')->call('submitTyped')
            ->assertSee('Pat Tester')
            ->call('checkInHousehold', $other->id)
            ->assertSet('result.title', 'Checked in')
            ->assertSet('search', '');
        $this->assertTrue($other->refresh()->isCheckedIn());

        $page->set('typed', 'nobody')->call('submitTyped')->assertSee('No finished registration this year matches');
    }

    public function test_staff_can_undo_a_check_in_from_the_list(): void
    {
        $household = $this->household('2027-12-18 09:00');
        $this->checkInAt('09:00', $household);

        Livewire::test(CheckIn::class)
            ->callTableAction('undo', $household)
            ->assertCanNotSeeTableRecords([$household]);

        $this->assertFalse($household->refresh()->isCheckedIn());
    }

    public function test_only_people_with_the_permission_can_check_households_in(): void
    {
        $this->get('/check-in')->assertOk();

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        $this->get('/check-in')->assertForbidden();

        // A level for pickup day alone does not open the registrations.
        $helper = Role::findOrCreate('Pickup helper')->syncPermissions([Permission::RunPickup]);
        $this->actingAs(User::factory()->create()->assignRole($helper));
        $this->get('/check-in')->assertOk();
        $this->get('/households')->assertForbidden();
    }
}
