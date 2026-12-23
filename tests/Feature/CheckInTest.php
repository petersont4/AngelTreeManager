<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\ProgramYear;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    private function family(string $pickupAt, array $answers = []): Family
    {
        $family = Family::factory()->for($this->year)->create($answers);
        $family->forceFill(['pickup_at' => $pickupAt, 'completed_at' => '2027-11-05 10:00'])->save();

        return $family;
    }

    private function checkInAt(string $time, Family $family): void
    {
        $this->travelTo("2027-12-18 {$time}");

        $this->assertTrue($family->checkIn($this->staff));
    }

    public function test_checking_in_saves_the_time_and_who_did_it_once(): void
    {
        $family = $this->family('2027-12-18 09:00');
        $this->checkInAt('08:55', $family);

        $this->travelTo('2027-12-18 09:30');
        $this->assertFalse($family->checkIn(User::factory()->create()));

        $family->refresh();
        $this->assertSame('08:55', $family->checked_in_at->format('H:i'));
        $this->assertTrue($family->checkedInBy->is($this->staff));
        $this->assertFalse($family->arrived_late);
    }

    public function test_a_family_is_late_once_its_own_time_slot_is_over(): void
    {
        [$onTime, $late] = [$this->family('2027-12-18 09:00'), $this->family('2027-12-18 09:00')];

        $this->checkInAt('09:04:59', $onTime);
        $this->checkInAt('09:05', $late);

        $this->assertFalse($onTime->arrived_late);
        $this->assertTrue($late->arrived_late);
    }

    public function test_families_wait_by_appointment_then_number_whatever_order_they_arrive_in(): void
    {
        [$first, $second, $third] = [
            $this->family('2027-12-18 09:00'), $this->family('2027-12-18 09:00'), $this->family('2027-12-18 09:05'),
        ];

        $this->checkInAt('08:40', $third);
        $this->checkInAt('08:45', $second);
        $this->checkInAt('08:50', $first);

        $this->assertSame([1, 2, 3], Family::query()->waiting()->pluck('number')->all());
    }

    public function test_late_families_wait_until_appointments_are_caught_up(): void
    {
        $lateSecond = $this->family('2027-12-18 09:05');
        $lateFirst = $this->family('2027-12-18 09:00');
        $due = $this->family('2027-12-18 09:25');
        $early = $this->family('2027-12-18 09:35');

        $this->checkInAt('09:20', $lateSecond);
        $this->checkInAt('09:21', $lateFirst);
        $this->checkInAt('09:22', $due);
        $this->checkInAt('09:23', $early);

        $this->travelTo('2027-12-18 09:30');
        $waiting = fn () => Family::query()->waiting()->pluck('id')->all();
        $this->assertSame([$due->id, $lateFirst->id, $lateSecond->id, $early->id], $waiting());

        // Once its time comes, the early family goes before the late ones.
        $this->travelTo('2027-12-18 09:35');
        $this->assertSame([$due->id, $early->id, $lateFirst->id, $lateSecond->id], $waiting());
    }

    public function test_the_waiting_list_is_for_today_and_the_current_year(): void
    {
        $family = $this->family('2027-12-18 09:00');
        $this->checkInAt('09:00', $family);
        $this->assertCount(1, Family::query()->waiting()->get());

        $this->travelTo('2027-12-19 09:00');
        $this->assertCount(0, Family::query()->waiting()->get());
        $this->assertFalse($family->isCheckedIn());

        // It can come back the next day, and is late then.
        $this->assertTrue($family->checkIn($this->staff));
        $this->assertTrue($family->arrived_late);

        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();
        $this->assertCount(0, Family::query()->waiting()->get());
    }

    public function test_a_check_in_can_be_undone(): void
    {
        $family = $this->family('2027-12-18 09:00');
        $this->checkInAt('09:10', $family);

        $family->undoCheckIn();

        $this->assertCount(0, Family::query()->waiting()->get());
        $this->assertNull($family->refresh()->checked_in_by);
        $this->assertFalse($family->arrived_late);
    }
}
