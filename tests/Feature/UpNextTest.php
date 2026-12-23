<?php

namespace Tests\Feature;

use App\Filament\Pages\CheckIn;
use App\Filament\Pages\GiftCards;
use App\Filament\Pages\PickUpBag;
use App\Filament\Pages\UpNext;
use App\Models\Household;
use App\Models\PaperForm;
use App\Models\ProgramYear;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UpNextTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-18 09:00');
        $this->staff = User::factory()->create(['name' => 'Sam Staff'])->assignRole('Staff');
        $this->actingAs($this->staff);

        $this->year = ProgramYear::factory()->create(['year' => 2027, 'appointment_minutes' => 5]);
        $this->year->makeCurrent();
    }

    private function household(string $pickupAt = '2027-12-18 09:00', bool $checkedIn = true): Household
    {
        $household = Household::factory()->for($this->year)->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example']);
        $household->forceFill(['pickup_at' => $pickupAt, 'completed_at' => '2027-11-05 10:00'])->save();

        if ($checkedIn) {
            $household->checkIn($this->staff);
        }

        return $household;
    }

    /** A new appointment card, linked to the household if there is one. */
    private function card(?Household $household = null): string
    {
        $card = PaperForm::query()->firstWhere('batch', PaperForm::createBatch(1));

        if ($household) {
            $card->giveTo($household);
        }

        return $card->code;
    }

    /** A household that was called up and had its ID checked. */
    private function checkedHousehold(): Household
    {
        $household = $this->household();
        $household->callUp($this->staff);
        $household->checkPickupId($this->staff);

        return $household;
    }

    public function test_call_next_calls_the_first_household_on_the_list_without_a_scan(): void
    {
        $second = $this->household('2027-12-18 09:05');
        $first = $this->household('2027-12-18 09:00');

        $page = Livewire::test(CheckIn::class)
            ->assertSet('next.id', $first->id)
            ->call('callNext', $first->id)
            ->assertSet('result.title', 'Called up')
            ->assertSet('result.household.name', 'Maria Example')
            ->assertSet('next.id', $second->id)
            ->assertCanNotSeeTableRecords([$first]);

        $first->refresh();
        $this->assertTrue($first->isCalledUp());
        $this->assertTrue($first->calledUpBy->is($this->staff));
        $this->assertSame([$first->id], Household::query()->calledUp()->pluck('id')->all());

        $page->call('callNext', $second->id)->assertSet('next', null);
    }

    public function test_pressing_call_next_twice_calls_one_household(): void
    {
        $first = $this->household();
        $second = $this->household();

        Livewire::test(CheckIn::class)
            ->call('callNext', $first->id)
            ->call('callNext', $first->id)
            ->assertSet('result.title', 'This household is not waiting any more');

        $this->assertSame([$first->id], Household::query()->calledUp()->pluck('id')->all());
        $this->assertSame([$second->id], Household::query()->waiting()->pluck('id')->all());
    }

    public function test_a_household_can_be_called_out_of_order(): void
    {
        $first = $this->household();
        $second = $this->household();

        Livewire::test(CheckIn::class)
            ->callTableAction('callUp', $second)
            ->assertSet('result.household.id', $second->id)
            ->assertSet('next.id', $first->id);

        $this->assertTrue($second->refresh()->isCalledUp());
    }

    public function test_called_households_show_up_for_the_id_check(): void
    {
        $household = $this->household();
        $page = Livewire::test(UpNext::class)->assertSee('Nobody is waiting for an ID check')->assertDontSee('27001');

        // Called on another device.
        Household::query()->find($household->id)->callUp($this->staff);

        $page->call('$refresh')
            ->assertSee(['Maria Example', '27001', PickUpBag::getUrl(['household' => $household])])
            ->call('markIdChecked', $household->id)
            ->assertNotified('ID checked for 27001')
            ->assertSee('Nobody is waiting for an ID check');

        $household->refresh();
        $this->assertSame('09:00', $household->pickup_id_checked_at->format('H:i'));
        $this->assertTrue($household->pickupIdCheckedBy->is($this->staff));

        // The number stays on the warehouse display until the household has its bag.
        $this->assertCount(1, Household::query()->calledUp()->get());
    }

    public function test_the_id_can_be_checked_later_on_the_household_page(): void
    {
        $household = $this->household();
        $household->callUp($this->staff);
        $this->assertFalse($household->markPickedUp($this->staff));

        Livewire::test(PickUpBag::class, ['household' => $household])
            ->assertActionHidden('pickedUp')
            ->callAction('idChecked')
            ->assertActionHidden('idChecked')
            ->callAction('undoIdCheck')
            ->assertActionHidden('pickedUp')
            ->callAction('idChecked')
            ->callAction('pickedUp')
            ->assertRedirect(GiftCards::getUrl());

        $this->assertTrue($household->refresh()->isPickedUp());
    }

    public function test_the_id_check_says_when_the_call_was_undone(): void
    {
        $household = $this->household();
        $household->callUp($this->staff);
        $page = Livewire::test(UpNext::class);
        Household::query()->find($household->id)->undoCallUp();

        $page->call('markIdChecked', $household->id)->assertNotified('27001 is not called up any more');

        $this->assertFalse($household->refresh()->isPickupIdChecked());
    }

    public function test_picked_up_closes_the_page_and_takes_the_bag_off_the_display(): void
    {
        $household = $this->checkedHousehold();

        Livewire::test(PickUpBag::class, ['household' => $household])
            ->callAction('pickedUp')
            ->assertRedirect(GiftCards::getUrl());

        $household->refresh();
        $this->assertTrue($household->isPickedUp());
        $this->assertTrue($household->pickedUpBy->is($this->staff));
        $this->assertCount(0, Household::query()->calledUp()->get());
        $this->assertFalse($household->checkIn($this->staff));

        Livewire::test(PickUpBag::class, ['household' => $household])
            ->assertActionHidden('pickedUp')
            ->callAction('undoPickedUp');

        $this->assertTrue($household->refresh()->isCalledUp());
        $this->assertNull($household->picked_up_by);
    }

    public function test_undoing_a_call_gives_the_household_its_place_back(): void
    {
        $first = $this->household();
        $second = $this->household();
        $first->callUp($this->staff);
        $first->checkPickupId($this->staff);
        $this->assertFalse($first->undoCheckIn());

        Livewire::test(PickUpBag::class, ['household' => $first])
            ->callAction('undoCallUp')
            ->assertRedirect(GiftCards::getUrl());

        $this->assertSame([$first->id, $second->id], Household::query()->waiting()->pluck('id')->all());
        $this->assertNull($first->refresh()->called_up_by);
        $this->assertFalse($first->isPickupIdChecked());

        // Its page has nothing to show any more.
        Livewire::test(PickUpBag::class, ['household' => $first])->assertRedirect(GiftCards::getUrl());
    }

    public function test_an_open_page_notices_what_someone_else_did(): void
    {
        $household = $this->checkedHousehold();
        $page = Livewire::test(PickUpBag::class, ['household' => $household]);

        Household::query()->find($household->id)->undoCallUp();

        $page->call('refreshHousehold')
            ->assertNotified("Someone else already changed household {$household->full_number}")
            ->assertRedirect(GiftCards::getUrl());
        $this->assertFalse($household->refresh()->isPickedUp());
    }

    public function test_a_household_that_never_came_for_its_bag_can_come_back_another_day(): void
    {
        $household = $this->household();
        $household->callUp($this->staff);

        $this->travelTo('2027-12-19 09:00');
        $this->assertCount(0, Household::query()->calledUp()->get());
        $this->assertTrue($household->checkIn($this->staff));
        $this->assertCount(1, Household::query()->waiting()->get());
        $this->assertTrue($household->callUp($this->staff));
    }

    public function test_a_bag_that_is_not_marked_ready_is_pointed_out(): void
    {
        $household = $this->household();
        $household->callUp($this->staff);
        $url = PickUpBag::getUrl(['household' => $household]);
        $waiting = $this->household();

        Livewire::test(CheckIn::class)->assertSet('next.isBagReady', false);
        $this->get($url)->assertSee("This household's bag isn't marked ready yet");

        $household->markBagReady($this->staff);
        $waiting->markBagReady($this->staff);

        Livewire::test(CheckIn::class)->assertSet('next.isBagReady', true);
        $this->get($url)->assertDontSee("This household's bag isn't marked ready yet");
    }

    public function test_checking_in_explains_a_household_that_was_called_up_or_has_its_bag(): void
    {
        $household = $this->household();
        $household->callUp($this->staff);
        $card = $this->card($household);

        Livewire::test(CheckIn::class)
            ->call('scan', $card)
            ->assertSet('result.title', 'Already called up');

        $household->checkPickupId($this->staff);
        $household->markPickedUp($this->staff);

        $this->travelTo('2027-12-19 09:00');
        Livewire::test(CheckIn::class)
            ->call('scan', $card)
            ->assertSet('result.title', 'This household already has its bag');
        $this->assertCount(0, Household::query()->waiting()->get());
    }

    public function test_a_button_leads_to_the_gift_cards_page(): void
    {
        Livewire::test(UpNext::class)
            ->assertActionVisible('giftCards')
            ->assertActionHasUrl('giftCards', GiftCards::getUrl());
    }

    public function test_it_needs_the_pickup_day_permission(): void
    {
        $household = $this->household();
        $household->callUp($this->staff);
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        $this->get(UpNext::getUrl())->assertForbidden();
        $this->get(PickUpBag::getUrl(['household' => $household]))->assertForbidden();
    }
}
