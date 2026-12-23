<?php

namespace Tests\Feature;

use App\Filament\Pages\CheckIn;
use App\Filament\Pages\PickUpBag;
use App\Filament\Pages\UpNext;
use App\Models\Family;
use App\Models\PaperForm;
use App\Models\ProgramYear;
use App\Models\User;
use App\Support\Barcode;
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

    private function family(string $pickupAt = '2027-12-18 09:00', bool $checkedIn = true): Family
    {
        $family = Family::factory()->for($this->year)->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example']);
        $family->forceFill(['pickup_at' => $pickupAt, 'completed_at' => '2027-11-05 10:00'])->save();

        if ($checkedIn) {
            $family->checkIn($this->staff);
        }

        return $family;
    }

    /** A new appointment card, linked to the family if there is one. */
    private function card(?Family $family = null): string
    {
        $card = PaperForm::query()->firstWhere('batch', PaperForm::createBatch(1));

        if ($family) {
            $card->giveTo($family);
        }

        return $card->code;
    }

    public function test_the_list_shows_waiting_families_in_calling_order(): void
    {
        $second = $this->family('2027-12-18 09:05');
        $first = $this->family('2027-12-18 09:00');
        $away = $this->family(checkedIn: false);
        $called = $this->family();
        $called->callUp($this->staff);

        Livewire::test(UpNext::class)
            ->assertCanSeeTableRecords([$first, $second], inOrder: true)
            ->assertCanNotSeeTableRecords([$away, $called])
            // The called-up family has a button to its page.
            ->assertSee(PickUpBag::getUrl(['family' => $called]));
    }

    public function test_scanning_a_card_calls_the_family_up_and_opens_its_page(): void
    {
        $family = $this->family();

        Livewire::test(UpNext::class)
            ->call('callUpByCode', Barcode::readable($this->card($family)))
            ->assertNotified('27001 is called up')
            ->assertRedirect(PickUpBag::getUrl(['family' => $family]));

        $family->refresh();
        $this->assertTrue($family->isCalledUp());
        $this->assertTrue($family->calledUpBy->is($this->staff));
        $this->assertSame([$family->id], Family::query()->calledUp()->pluck('id')->all());
        $this->assertCount(0, Family::query()->waiting()->get());

        $this->get(PickUpBag::getUrl(['family' => $family]))
            ->assertOk()
            ->assertSee(['27001', 'Maria Example', 'Picked up']);
    }

    public function test_scanning_again_keeps_the_first_call_and_opens_the_page(): void
    {
        $family = $this->family();
        $family->callUp($this->staff);
        $card = $this->card($family);

        $this->travelTo('2027-12-18 09:10');
        Livewire::test(UpNext::class)
            ->call('callUpByCode', $card)
            ->assertNotified('That family was already called up')
            ->assertRedirect(PickUpBag::getUrl(['family' => $family]));

        $this->assertSame('09:00', $family->refresh()->called_up_at->format('H:i'));

        $family->markPickedUp($this->staff);
        Livewire::test(UpNext::class)
            ->call('callUpByCode', $card)
            ->assertNotified('That family already has its bag');

        $this->assertCount(0, Family::query()->calledUp()->get());
    }

    public function test_cards_that_cannot_be_used_are_explained_and_nothing_is_sent(): void
    {
        $lastYear = ProgramYear::factory()->create(['year' => 2026]);
        $old = Family::factory()->for($lastYear)->create();

        foreach ([
            'That is not an appointment card' => 'NOTACODE',
            'That card has no family' => $this->card(),
            'That card is from another year' => $this->card($old),
            'That family is not checked in' => $this->card($this->family(checkedIn: false)),
        ] as $title => $code) {
            Livewire::test(UpNext::class)
                ->call('callUpByCode', $code)
                ->assertNotified($title)
                ->assertNoRedirect();
        }

        $this->assertSame(0, Family::query()->whereNotNull('called_up_at')->count());
    }

    public function test_a_family_without_its_card_is_called_up_from_the_list(): void
    {
        $family = $this->family();

        Livewire::test(UpNext::class)
            ->callTableAction('callUp', $family)
            ->assertRedirect(PickUpBag::getUrl(['family' => $family]));

        $this->assertTrue($family->refresh()->isCalledUp());
    }

    public function test_picked_up_closes_the_page_and_takes_the_bag_off_the_display(): void
    {
        $family = $this->family();
        $family->callUp($this->staff);

        Livewire::test(PickUpBag::class, ['family' => $family])
            ->callAction('pickedUp')
            ->assertRedirect(UpNext::getUrl());

        $family->refresh();
        $this->assertTrue($family->isPickedUp());
        $this->assertTrue($family->pickedUpBy->is($this->staff));
        $this->assertCount(0, Family::query()->calledUp()->get());
        $this->assertFalse($family->checkIn($this->staff));

        Livewire::test(PickUpBag::class, ['family' => $family])
            ->assertActionHidden('pickedUp')
            ->callAction('undoPickedUp');

        $this->assertTrue($family->refresh()->isCalledUp());
        $this->assertNull($family->picked_up_by);
    }

    public function test_undoing_a_call_gives_the_family_its_place_back(): void
    {
        $first = $this->family();
        $second = $this->family();
        $first->callUp($this->staff);
        $this->assertFalse($first->undoCheckIn());

        Livewire::test(PickUpBag::class, ['family' => $first])
            ->callAction('undoCallUp')
            ->assertRedirect(UpNext::getUrl());

        $this->assertSame([$first->id, $second->id], Family::query()->waiting()->pluck('id')->all());
        $this->assertNull($first->refresh()->called_up_by);

        // Its page has nothing to show any more.
        Livewire::test(PickUpBag::class, ['family' => $first])->assertRedirect(UpNext::getUrl());
    }

    public function test_an_open_page_notices_what_someone_else_did(): void
    {
        $family = $this->family();
        $family->callUp($this->staff);
        $page = Livewire::test(PickUpBag::class, ['family' => $family]);

        Family::query()->find($family->id)->undoCallUp();

        $page->callAction('pickedUp')
            ->assertNotified('Someone else already changed this family')
            ->assertRedirect(UpNext::getUrl());
        $this->assertFalse($family->refresh()->isPickedUp());
    }

    public function test_a_family_that_never_came_for_its_bag_can_come_back_another_day(): void
    {
        $family = $this->family();
        $family->callUp($this->staff);

        $this->travelTo('2027-12-19 09:00');
        $this->assertCount(0, Family::query()->calledUp()->get());
        $this->assertTrue($family->checkIn($this->staff));
        $this->assertCount(1, Family::query()->waiting()->get());
        $this->assertTrue($family->callUp($this->staff));
    }

    public function test_a_bag_that_is_not_marked_ready_is_pointed_out(): void
    {
        $family = $this->family();
        $family->callUp($this->staff);
        $url = PickUpBag::getUrl(['family' => $family]);
        $waiting = $this->family();

        Livewire::test(UpNext::class)->assertTableColumnStateSet('bag_ready_at', 'Bag not ready', $waiting);
        $this->get($url)->assertSee("This family's bag isn't marked ready yet");

        $family->markBagReady($this->staff);
        $waiting->markBagReady($this->staff);

        Livewire::test(UpNext::class)->assertTableColumnStateSet('bag_ready_at', null, $waiting);
        $this->get($url)->assertDontSee("This family's bag isn't marked ready yet");
    }

    public function test_checking_in_explains_a_family_that_was_called_up_or_has_its_bag(): void
    {
        $family = $this->family();
        $family->callUp($this->staff);
        $card = $this->card($family);

        Livewire::test(CheckIn::class)
            ->call('scan', $card)
            ->assertSet('result.title', 'Already called up');

        $family->markPickedUp($this->staff);

        $this->travelTo('2027-12-19 09:00');
        Livewire::test(CheckIn::class)
            ->call('scan', $card)
            ->assertSet('result.title', 'This family already has its bag');
        $this->assertCount(0, Family::query()->waiting()->get());
    }

    public function test_it_needs_the_pickup_day_permission(): void
    {
        $family = $this->family();
        $family->callUp($this->staff);
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        $this->get(UpNext::getUrl())->assertForbidden();
        $this->get(PickUpBag::getUrl(['family' => $family]))->assertForbidden();
    }
}
