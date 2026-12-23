<?php

namespace Tests\Feature;

use App\Models\Household;
use App\Models\ProgramYear;
use App\Models\User;
use App\Models\WaitingRoomVideo;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WaitingRoomDisplayTest extends TestCase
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

    private function household(?string $calledUpAt = null): Household
    {
        $household = Household::factory()->for($this->year)->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Lopez']);
        $household->forceFill(['pickup_at' => '2027-12-18 10:00:00', 'called_up_at' => $calledUpAt])->save();

        return $household;
    }

    public function test_it_shows_only_the_households_that_were_called_with_the_newest_first(): void
    {
        $this->household('2027-12-18 09:50:00');
        $this->household('2027-12-18 09:55:00');
        $this->household('2027-12-17 15:00:00');
        $this->household()->checkIn(User::factory()->create());

        $this->openAs('Waiting room display')->getJson('/waiting-room-display')
            ->assertOk()
            ->assertExactJson([
                'time' => '10:00 AM',
                'households' => [
                    ['number' => '27002', 'name' => 'Maria Lopez', 'isNew' => false],
                    ['number' => '27001', 'name' => 'Maria Lopez', 'isNew' => false],
                ],
                'videos' => [],
            ]);
    }

    public function test_it_plays_the_videos_in_their_order(): void
    {
        [$first, $second] = WaitingRoomVideo::factory()->count(2)->create();
        $first->forceFill(['position' => 5])->save();

        $this->openAs('Waiting room display')->getJson('/waiting-room-display')
            ->assertJsonPath('videos', [$second->url, $first->url]);
    }

    public function test_a_number_stays_from_the_call_until_the_bag_is_picked_up(): void
    {
        $staff = User::factory()->create();
        $household = $this->household();
        $this->openAs('Waiting room display');

        $shows = fn (array $numbers) => $this->assertSame(
            $numbers,
            array_column($this->getJson('/waiting-room-display')->json('households'), 'number'),
        );

        $this->assertTrue($household->checkIn($staff));
        $shows([]);

        $this->assertTrue($household->callUp($staff));
        $shows(['27001']);

        $this->assertTrue($household->undoCallUp());
        $shows([]);

        $this->assertTrue($household->callUp($staff));
        $this->assertTrue($household->checkPickupId($staff));
        $shows(['27001']);

        $this->assertTrue($household->markPickedUp($staff));
        $shows([]);
    }

    public function test_a_number_stands_out_for_the_first_minute(): void
    {
        $this->household('2027-12-18 10:00:00');
        $this->openAs('Waiting room display');

        $this->travel(59)->seconds();
        $this->getJson('/waiting-room-display')->assertJsonPath('households.0.isNew', true);

        $this->travel(2)->seconds();
        $this->getJson('/waiting-room-display')->assertJsonPath('households.0.isNew', false);
    }

    public function test_the_page_opens_with_the_households(): void
    {
        $this->household('2027-12-18 09:50:00');

        $this->openAs('Waiting room display')->get('/waiting-room-display')
            ->assertOk()
            ->assertSee('27001')
            ->assertSee('Maria Lopez');
    }

    public function test_it_works_before_a_year_is_set_up(): void
    {
        $this->year->delete();

        $this->openAs('Waiting room display')->get('/waiting-room-display')->assertOk();
    }

    public function test_the_display_account_sees_nothing_else(): void
    {
        $this->openAs('Waiting room display');

        $this->get('/')->assertRedirect('/waiting-room-display');
        $this->get('/displays')->assertOk()->assertSee('/waiting-room-display')->assertDontSee('/warehouse-display');
        $this->get('/warehouse-display')->assertForbidden();
        $this->get('/households')->assertForbidden();
    }

    public function test_others_need_the_permission(): void
    {
        $this->openAs('Warehouse display');

        $this->get('/waiting-room-display')->assertForbidden();
        $this->get('/displays')->assertOk()->assertDontSee('/waiting-room-display');
    }

    public function test_a_screen_that_is_logged_out_is_told_so_and_sent_to_the_login_page(): void
    {
        $this->getJson('/waiting-room-display')->assertUnauthorized();
        $this->get('/waiting-room-display')->assertRedirect('/login');
    }
}
