<?php

namespace Tests\Feature;

use App\Enums\FamilyStatus;
use App\Filament\Pages\GiftCards;
use App\Filament\Pages\PickUpBag;
use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\Families\Pages\ListFamilies;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Models\Family;
use App\Models\GiftCard;
use App\Models\ProgramYear;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GiftCardTest extends TestCase
{
    use RefreshDatabase;

    /** A picture of one pixel. */
    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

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

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->year->giftCardAmounts()->createMany([
            ['people' => 1, 'amount' => 25],
            ['people' => 4, 'amount' => 75],
        ]);
    }

    /** A guardian with this many children and other household members, called up a moment ago. */
    private function family(int $children = 1, int $others = 0, bool $idChecked = true): Family
    {
        $family = Family::factory()->for($this->year)->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example']);
        $family->forceFill(['pickup_at' => '2027-12-18 09:00', 'completed_at' => '2027-11-05 10:00'])->save();

        for ($i = 0; $i < $children; $i++) {
            $family->children()->create(['first_name' => 'Ana', 'last_name' => 'Example']);
        }

        for ($i = 0; $i < $others; $i++) {
            $family->householdMembers()->create(['first_name' => 'Luis', 'last_name' => 'Example']);
        }

        $family->checkIn($this->staff);
        $family->callUp($this->staff);

        if ($idChecked) {
            $family->checkPickupId($this->staff);
        }

        return $family;
    }

    public function test_the_amount_counts_everyone_in_the_household(): void
    {
        $this->assertSame(25.0, $this->family(children: 2)->giftCardAmount());
        $this->assertSame(75.0, $this->family(children: 2, others: 1)->giftCardAmount());
        $this->assertSame(75.0, $this->family(children: 6, others: 2)->giftCardAmount());
    }

    public function test_the_list_shows_called_up_families_with_their_amount(): void
    {
        $big = $this->family(children: 3, idChecked: false);
        $small = $this->family();
        $gone = $this->family();
        $gone->markPickedUp($this->staff, '1234', self::SIGNATURE);

        Livewire::test(GiftCards::class)
            ->assertCanSeeTableRecords([$small, $big], inOrder: true)
            ->assertCanNotSeeTableRecords([$gone])
            ->assertTableColumnFormattedStateSet('gift_card_amount', '$25', $small)
            ->assertTableColumnFormattedStateSet('gift_card_amount', '$75', $big)
            ->assertTableColumnStateSet('pickup_id_checked_at', 'ID checked', $small)
            ->assertTableColumnStateSet('pickup_id_checked_at', 'ID not checked', $big);
    }

    public function test_picked_up_saves_the_card_and_the_signature(): void
    {
        $family = $this->family();

        Livewire::test(PickUpBag::class, ['family' => $family])
            ->assertSee(['27001', 'Maria Example', '$25', '2 people', '9:00 AM by Sam Staff'])
            ->set('lastFour', '0042')
            ->set('signature', self::SIGNATURE)
            ->callAction('pickedUp')
            ->assertHasNoErrors()
            ->assertNotified('27001 is picked up')
            ->assertRedirect(GiftCards::getUrl());

        $family->refresh();
        $this->assertTrue($family->isPickedUp());
        $this->assertSame('0042', $family->giftCard->last_four);
        $this->assertSame(25.0, $family->giftCard->amount);
        $this->assertSame(self::SIGNATURE, $family->giftCard->signature);
        $this->assertTrue($family->giftCard->givenBy->is($this->staff));
        // The number left the warehouse display.
        $this->assertCount(0, Family::query()->calledUp()->get());

        $this->get(FamilyResource::getUrl('view', ['record' => $family]))
            ->assertOk()
            ->assertSee(['0042', self::SIGNATURE]);
    }

    public function test_the_warehouse_display_follows_the_gift_card_page(): void
    {
        $family = $this->family(idChecked: false);
        $screen = User::factory()->create()->assignRole('Warehouse display');
        $shows = fn (?string $ready, int $upNext) => $this->actingAs($screen)->getJson('/warehouse-display')
            ->assertJsonPath('families.ready', $ready)
            ->assertJsonCount($upNext, 'families.upNext');
        $page = fn () => Livewire::actingAs($this->staff)->test(PickUpBag::class, ['family' => $family->fresh()]);

        $shows(null, 1);

        $page()->callAction('idChecked');
        $shows('27001', 0);

        $page()->set('lastFour', '1234')->set('signature', self::SIGNATURE)->callAction('pickedUp');
        $shows(null, 0);

        $page()->callAction('undoPickedUp');
        $shows('27001', 0);
    }

    public function test_the_id_has_to_be_checked_and_can_be_checked_here(): void
    {
        $family = $this->family(idChecked: false);

        $this->assertFalse($family->markPickedUp($this->staff, '1234', self::SIGNATURE));

        Livewire::test(PickUpBag::class, ['family' => $family])
            ->set('lastFour', '1234')
            ->set('signature', self::SIGNATURE)
            ->assertActionHidden('pickedUp')
            ->callAction('idChecked')
            ->callAction('pickedUp')
            ->assertHasNoErrors();

        $this->assertTrue($family->fresh()->isPickedUp());
        $this->assertTrue($family->fresh()->pickupIdCheckedBy->is($this->staff));
    }

    public function test_an_id_checked_elsewhere_after_the_page_was_opened_counts(): void
    {
        $family = $this->family(idChecked: false);
        $page = Livewire::test(PickUpBag::class, ['family' => $family]);

        Family::find($family->id)->checkPickupId($this->staff);

        $page->call('refreshFamily')
            ->set('lastFour', '1234')
            ->set('signature', self::SIGNATURE)
            ->callAction('pickedUp');

        $this->assertTrue($family->fresh()->isPickedUp());
    }

    public function test_the_digits_and_the_signature_are_required(): void
    {
        $family = $this->family();
        $page = Livewire::test(PickUpBag::class, ['family' => $family]);

        $page->callAction('pickedUp')
            ->assertHasErrors(['lastFour' => 'required', 'signature' => 'required']);

        foreach (['123', '12a4', '12345'] as $digits) {
            $page->set('lastFour', $digits)->callAction('pickedUp')->assertHasErrors('lastFour');
            $this->assertFalse($family->fresh()->markPickedUp($this->staff, $digits, self::SIGNATURE));
        }

        foreach (['hello', 'data:image/svg+xml;base64,PHN2Zz4=', 'data:image/png;base64,aGVsbG8=', '" onerror="alert(1)'] as $signature) {
            $page->set('signature', $signature)->callAction('pickedUp')->assertHasErrors('signature');
            $this->assertFalse($family->fresh()->markPickedUp($this->staff, '1234', $signature));
        }

        $this->assertFalse($family->fresh()->isPickedUp());
        $this->assertSame(0, GiftCard::count());
    }

    public function test_a_year_without_amounts_only_needs_the_id_check(): void
    {
        $this->year->giftCardAmounts()->delete();
        $family = $this->family();

        Livewire::test(PickUpBag::class, ['family' => $family])
            ->assertSee('None this year')
            ->assertDontSee('Last 4 digits of the gift card')
            ->callAction('pickedUp')
            ->assertHasNoErrors()
            ->assertRedirect(GiftCards::getUrl());

        $this->assertTrue($family->fresh()->isPickedUp());
        $this->assertNull($family->fresh()->giftCard);
    }

    public function test_the_status_says_picked_up_until_it_is_undone(): void
    {
        $unfinished = Family::factory()->for($this->year)->create();
        $waiting = $this->family();
        $family = $this->family();
        $family->markPickedUp($this->staff, '1234', self::SIGNATURE);

        Livewire::test(ListFamilies::class)
            ->assertTableColumnStateSet('status', FamilyStatus::PickedUp, $family)
            ->assertTableColumnStateSet('status', FamilyStatus::Finished, $waiting)
            ->assertTableColumnStateSet('status', FamilyStatus::NotFinished, $unfinished)
            ->assertCanSeeTableRecords([$family, $waiting, $unfinished])
            ->filterTable('status', FamilyStatus::PickedUp->value)
            ->assertCanSeeTableRecords([$family])->assertCanNotSeeTableRecords([$waiting, $unfinished])
            ->filterTable('status', FamilyStatus::Finished->value)
            ->assertCanSeeTableRecords([$waiting])->assertCanNotSeeTableRecords([$family, $unfinished])
            ->filterTable('status', FamilyStatus::NotFinished->value)
            ->assertCanSeeTableRecords([$unfinished])->assertCanNotSeeTableRecords([$family, $waiting]);

        $page = fn (Family $family) => Livewire::test(ViewFamily::class, ['record' => $family->id]);
        $page($family)->assertSchemaComponentVisible('status', 'content');
        $page($waiting)->assertSchemaComponentHidden('status', 'content')->assertDontSee('Picked up');

        $family->undoPickedUp();

        Livewire::test(ListFamilies::class)->assertTableColumnStateSet('status', FamilyStatus::Finished, $family);
        $page($family)->assertSchemaComponentHidden('status', 'content')->assertDontSee('Picked up');
    }

    public function test_the_card_can_be_corrected_and_keeps_its_amount(): void
    {
        $family = $this->family();
        $family->markPickedUp($this->staff, '1234', self::SIGNATURE);

        // Neither of these changes what was given.
        $this->year->giftCardAmounts()->update(['amount' => 10]);
        $family->children()->create(['first_name' => 'Leo', 'last_name' => 'Example']);

        Livewire::test(PickUpBag::class, ['family' => $family->fresh()])
            ->assertSee(['Picked up', '1234', '$25'])
            ->callAction('undoPickedUp')
            ->assertRedirect(PickUpBag::getUrl(['family' => $family]));

        $this->assertTrue($family->fresh()->isCalledUp());

        Livewire::test(PickUpBag::class, ['family' => $family->fresh()])
            ->assertSet('lastFour', '1234')
            ->assertSet('signature', self::SIGNATURE)
            ->set('lastFour', '5678')
            ->callAction('pickedUp');

        $this->assertSame(1, GiftCard::count());
        $this->assertSame('5678', $family->fresh()->giftCard->last_four);
        $this->assertSame(25.0, $family->fresh()->giftCard->amount);
    }

    public function test_two_people_cannot_finish_the_same_pickup(): void
    {
        $family = $this->family();
        $page = Livewire::test(PickUpBag::class, ['family' => $family])
            ->set('lastFour', '9999')
            ->set('signature', self::SIGNATURE);

        Family::find($family->id)->markPickedUp($this->staff, '1234', self::SIGNATURE);

        $page->call('mountAction', 'pickedUp')
            ->assertSee(['Not picked up after all', '1234']);

        $this->assertSame('1234', $family->fresh()->giftCard->last_four);
    }

    public function test_only_pickup_day_staff_can_open_it(): void
    {
        $family = $this->family();
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        $this->get(GiftCards::getUrl())->assertForbidden();
        $this->get(PickUpBag::getUrl(['family' => $family]))->assertForbidden();
    }

    public function test_a_family_that_is_not_called_up_goes_back_to_the_list(): void
    {
        $family = $this->family(idChecked: false);
        $family->undoCallUp();

        $this->get(PickUpBag::getUrl(['family' => $family]))->assertRedirect(GiftCards::getUrl());
    }
}
