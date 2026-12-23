<?php

namespace Tests\Feature;

use App\Enums\PickupItem;
use App\Models\Household;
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

    private function household(?string $calledUpAt, ?ProgramYear $year = null): Household
    {
        $household = Household::factory()->for($year ?? $this->year)->create(['guardian_last_name' => 'Secretname']);
        $household->forceFill(['called_up_at' => $calledUpAt])->save();

        return $household;
    }

    /** @param  array<string, string|null>  $times */
    private function calledUpHousehold(array $times): Household
    {
        $household = $this->household($times['called_up_at']);
        $household->forceFill($times)->save();

        return $household;
    }

    public function test_it_shows_the_household_at_the_gift_card_spot_and_then_the_others_that_were_called(): void
    {
        $this->calledUpHousehold(['called_up_at' => '2027-12-18 09:50:00']);
        $this->calledUpHousehold(['called_up_at' => '2027-12-18 09:45:00']);
        $this->calledUpHousehold(['called_up_at' => '2027-12-18 09:48:00', 'pickup_id_checked_at' => '2027-12-18 09:49:00']);
        $this->calledUpHousehold(['called_up_at' => '2027-12-18 09:40:00', 'pickup_id_checked_at' => '2027-12-18 09:51:00']);
        $this->calledUpHousehold(['called_up_at' => '2027-12-18 09:30:00', 'pickup_id_checked_at' => '2027-12-18 09:31:00', 'picked_up_at' => '2027-12-18 09:35:00']);
        $this->household(null);

        $this->openAs('Warehouse display')->getJson('/warehouse-display')
            ->assertOk()
            ->assertExactJson([
                'time' => '10:00 AM',
                'households' => [
                    'ready' => ['number' => '27004', 'items' => null],
                    'upNext' => [
                        ['number' => '27003', 'items' => null, 'isNew' => false],
                        ['number' => '27002', 'items' => null, 'isNew' => false],
                        ['number' => '27001', 'items' => null, 'isNew' => false],
                    ],
                    'checkedIn' => [],
                ],
            ]);
    }

    public function test_checked_in_households_are_in_the_order_they_will_be_called(): void
    {
        foreach (['2027-12-18 09:55:00', '2027-12-18 09:50:00', '2027-12-18 09:55:00'] as $time) {
            $this->household(null)->forceFill(['pickup_at' => $time, 'checked_in_at' => '2027-12-18 09:45:00'])->save();
        }

        $this->openAs('Warehouse display')->getJson('/warehouse-display')
            ->assertJsonPath('households.checkedIn.*.number', ['27002', '27001', '27003']);
    }

    public function test_each_number_comes_with_what_to_bring_once_the_bag_is_ready(): void
    {
        $staff = User::factory()->create();
        $times = ['called_up_at' => '2027-12-18 09:50:00'];

        $atGiftCards = $this->calledUpHousehold([...$times, 'pickup_id_checked_at' => '2027-12-18 09:51:00']);
        $upNext = $this->calledUpHousehold($times);
        $checkedIn = $this->household(null);
        $checkedIn->forceFill(['pickup_at' => '2027-12-18 09:55:00', 'checked_in_at' => '2027-12-18 09:45:00'])->save();
        $this->openAs('Warehouse display');

        $this->getJson('/warehouse-display')
            ->assertJsonPath('households.ready.items', null)
            ->assertJsonPath('households.upNext.0.items', null)
            ->assertJsonPath('households.checkedIn.0.items', null);

        foreach ([$atGiftCards, $upNext, $checkedIn] as $household) {
            $household->markBagReady($staff);
        }
        $atGiftCards->changePickupItem(PickupItem::Bag, 1);
        $atGiftCards->changePickupItem(PickupItem::Bike, 1);
        $upNext->changePickupItem(PickupItem::LargeBox, 1);

        $this->getJson('/warehouse-display')
            ->assertJsonPath('households.ready.items', '2 bags + bike')
            ->assertJsonPath('households.upNext.0.items', '1 bag + large box')
            ->assertJsonPath('households.checkedIn.0.items', '1 bag');
    }

    public function test_a_household_moves_along_the_screen_with_the_steps_of_pickup_day(): void
    {
        $staff = User::factory()->create();
        $household = $this->household(null);
        $household->forceFill(['pickup_at' => '2027-12-18 10:00:00'])->save();
        $this->openAs('Warehouse display');

        $shows = function (?string $ready = null, array $upNext = [], array $checkedIn = []) {
            $households = $this->getJson('/warehouse-display')->json('households');

            $this->assertSame($ready, $households['ready']['number'] ?? null);
            $this->assertSame($upNext, array_column($households['upNext'], 'number'));
            $this->assertSame($checkedIn, array_column($households['checkedIn'], 'number'));
        };

        $shows();

        $this->assertTrue($household->checkIn($staff));
        $shows(checkedIn: ['27001']);

        $this->assertTrue($household->callUp($staff));
        $shows(upNext: ['27001']);

        $this->assertTrue($household->undoCallUp());
        $shows(checkedIn: ['27001']);

        $this->assertTrue($household->callUp($staff));
        $this->assertTrue($household->checkPickupId($staff));
        $shows(ready: '27001');

        $this->assertTrue($household->markPickedUp($staff));
        $shows();
    }

    public function test_a_household_stands_out_for_the_first_half_minute_after_its_call(): void
    {
        $this->household('2027-12-18 10:00:00');
        $this->openAs('Warehouse display');

        $this->getJson('/warehouse-display')->assertJsonPath('households.upNext.0.isNew', true);

        $this->travel(31)->seconds();
        $this->getJson('/warehouse-display')->assertJsonPath('households.upNext.0.isNew', false);
    }

    public function test_calls_from_another_day_or_year_are_left_out(): void
    {
        $this->household('2027-12-17 15:00:00');
        $this->household('2027-12-18 09:00:00', year: ProgramYear::factory()->create(['year' => 2026]));

        $this->openAs('Warehouse display')->getJson('/warehouse-display')->assertJsonPath('households.upNext', []);
    }

    public function test_the_page_opens_with_the_numbers_but_no_names(): void
    {
        $this->household('2027-12-18 09:50:00');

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

        $this->get('/')->assertRedirect('/warehouse-display');
        $this->get('/dashboard')->assertOk()->assertSee('/warehouse-display');
        $this->get('/households')->assertForbidden();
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
