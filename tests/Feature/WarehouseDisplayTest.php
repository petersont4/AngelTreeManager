<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\ProgramYear;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WarehouseDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2027-12-18 10:00:00'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
    }

    private function openAs(string $role): self
    {
        return $this->actingAs(User::factory()->create()->assignRole($role));
    }

    private function family(?string $calledUpAt, ?string $pickedUpAt = null, ?ProgramYear $year = null): Family
    {
        $family = Family::factory()->for($year ?? $this->year)->create(['guardian_last_name' => 'Secretname']);
        $family->forceFill(['called_up_at' => $calledUpAt, 'picked_up_at' => $pickedUpAt])->save();

        return $family;
    }

    public function test_it_lists_the_bags_still_to_get_with_the_first_call_first(): void
    {
        $this->family('2027-12-18 09:50:00');
        $this->family('2027-12-18 09:40:00')->forceFill(['bag_ready_at' => now()])->save();
        $this->family(null);
        $this->family('2027-12-18 09:30:00', '2027-12-18 09:45:00');

        $this->openAs('Warehouse display')->getJson('/warehouse-display')
            ->assertOk()
            ->assertExactJson([
                'time' => '10:00 AM',
                'bags' => [
                    ['number' => '27002', 'isReady' => true, 'isNew' => false],
                    ['number' => '27001', 'isReady' => false, 'isNew' => false],
                ],
            ]);
    }

    public function test_a_bag_comes_and_goes_with_the_steps_of_pickup_day(): void
    {
        $staff = User::factory()->create();
        $family = Family::factory()->for($this->year)->create();
        $family->forceFill(['pickup_at' => '2027-12-18 10:00:00'])->save();
        $this->openAs('Warehouse display');

        $shows = fn (int $bags) => $this->getJson('/warehouse-display')->assertJsonCount($bags, 'bags');

        $this->assertTrue($family->checkIn($staff));
        $shows(0);

        $this->assertTrue($family->callUp($staff));
        $shows(1);

        $this->assertTrue($family->undoCallUp());
        $shows(0);

        $this->assertTrue($family->callUp($staff));
        $this->assertTrue($family->checkPickupId($staff));
        $shows(1);

        $this->assertTrue($family->markPickedUp($staff));
        $shows(0);

        $this->assertTrue($family->undoPickedUp());
        $shows(1);
    }

    public function test_a_bag_stands_out_for_the_first_half_minute(): void
    {
        $this->family('2027-12-18 10:00:00');
        $this->openAs('Warehouse display');

        $this->getJson('/warehouse-display')->assertJsonPath('bags.0.isNew', true);

        $this->travel(31)->seconds();
        $this->getJson('/warehouse-display')->assertJsonPath('bags.0.isNew', false);
    }

    public function test_calls_from_another_day_or_year_are_left_out(): void
    {
        $this->family('2027-12-17 15:00:00');
        $this->family('2027-12-18 09:00:00', year: ProgramYear::factory()->create(['year' => 2026]));

        $this->openAs('Warehouse display')->getJson('/warehouse-display')->assertJsonPath('bags', []);
    }

    public function test_the_page_opens_with_the_numbers_but_no_names(): void
    {
        $this->family('2027-12-18 09:50:00');

        $this->openAs('Warehouse display')->get('/warehouse-display')
            ->assertOk()
            ->assertSee('27001')
            ->assertDontSee('Secretname');
    }

    public function test_it_works_before_a_year_is_set_up(): void
    {
        $this->year->delete();

        $this->openAs('Warehouse display')->get('/warehouse-display')->assertOk();
    }

    public function test_the_display_account_sees_nothing_else(): void
    {
        $this->openAs('Warehouse display');

        $this->get('/')->assertOk()->assertSee('/warehouse-display');
        $this->get('/families')->assertForbidden();
        $this->get('/tags')->assertForbidden();
    }

    public function test_others_need_the_permission(): void
    {
        $this->openAs('Volunteer');

        $this->get('/warehouse-display')->assertForbidden();
        $this->get('/')->assertDontSee('/warehouse-display');
    }

    public function test_a_screen_that_is_logged_out_is_told_so_and_sent_to_the_login_page(): void
    {
        $this->getJson('/warehouse-display')->assertUnauthorized();
        $this->get('/warehouse-display')->assertRedirect('/login');
    }
}
