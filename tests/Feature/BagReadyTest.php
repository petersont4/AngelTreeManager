<?php

namespace Tests\Feature;

use App\Enums\PickupItem;
use App\Enums\TagStepType;
use App\Filament\Pages\BagReady;
use App\Models\Household;
use App\Models\Location;
use App\Models\PaperForm;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use App\Models\Wish;
use App\Support\Barcode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BagReadyTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private Location $mall;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-10 10:00');
        $this->actingAs(User::factory()->create(['name' => 'Sam Staff'])->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);
        $this->year->locations()->attach($this->mall);
    }

    /** A household with one child and two printed gift tags. */
    private function household(?ProgramYear $year = null): Household
    {
        $household = Household::factory()->for($year ?? $this->year)->create(['guardian_first_name' => 'Secretname']);
        $child = $household->children()->create([
            'first_name' => 'Secretname', 'last_name' => 'Secretname', 'birthday' => '2021-03-04', 'gender' => 'girl',
            'shirt_size' => 'Youth S', 'pants_size' => '6X', 'shoe_size' => '12',
        ]);
        $child->wishes()->create(['position' => 1, 'description' => 'Art set']);
        $child->wishes()->create(['position' => 2, 'description' => 'Soccer ball']);
        $household->forceFill(['completed_at' => now(), 'pickup_at' => '2027-12-18 09:00'])->save();

        PrintRun::start($household->programYear, $this->mall, auth()->user(), $this->wishes($household));

        return $household;
    }

    /** @return Collection<int, Wish> */
    private function wishes(Household $household): Collection
    {
        return Wish::query()->whereIn('child_id', $household->children()->pluck('id'))->orderBy('position')->get();
    }

    private function receive(Wish $wish, bool $needsReprint = false): void
    {
        $wish->addStep($needsReprint ? TagStepType::NeedsReprint : TagStepType::Received, $wish->printRuns->first(), auth()->user());
    }

    private function printBagTag(Household $household): string
    {
        PrintRun::startBags($household->programYear, auth()->user(), new Collection([$household]));

        return $household->currentBagCode();
    }

    public function test_a_bag_with_every_gift_is_marked_ready(): void
    {
        $household = $this->household();
        $this->wishes($household)->each(fn (Wish $wish) => $this->receive($wish));

        Livewire::test(BagReady::class)
            ->call('scan', Barcode::readable($this->printBagTag($household)))
            ->assertSee('This bag is ready')
            ->assertSee('27001')
            ->assertDontSee('Secretname');

        $household->refresh();
        $this->assertTrue($household->isBagReady());
        $this->assertSame('2027-12-10 10:00', $household->bag_ready_at->format('Y-m-d H:i'));
        $this->assertSame('Sam Staff', $household->bagReadyBy->name);
        $this->assertSame(0, Wish::substituted()->count());
    }

    public function test_missing_wishes_have_to_be_confirmed_one_by_one(): void
    {
        $household = $this->household();
        [$first, $second] = $this->wishes($household)->all();

        $page = Livewire::test(BagReady::class)
            ->call('scan', $this->printBagTag($household))
            ->assertSee('Some gifts are missing')
            ->assertSee('27001-0001: Art set')
            ->assertSee('27001-0001: Soccer ball')
            ->call('confirmSubstitutes')
            ->assertHasFormErrors(['substituted'])
            ->fillForm(['substituted' => [$first->id]])
            ->call('confirmSubstitutes')
            ->assertHasFormErrors(['substituted']);

        $this->assertFalse($household->refresh()->isBagReady());
        $this->assertSame(0, Wish::substituted()->count());

        $page->fillForm(['substituted' => [$first->id, $second->id]])
            ->call('confirmSubstitutes')
            ->assertHasNoFormErrors()
            ->assertSee('This bag is ready');

        $this->assertTrue($household->refresh()->isBagReady());
        $this->assertTrue($second->refresh()->isSubstituted());
        $this->assertSame('Sam Staff', $second->substitutedBy->name);
        $this->assertSame('2027-12-10 10:00', $second->substituted_at->format('Y-m-d H:i'));
    }

    public function test_the_next_bag_lists_its_own_missing_wishes(): void
    {
        $codes = [$this->printBagTag($this->household()), $this->printBagTag($this->household())];

        Livewire::test(BagReady::class)
            ->call('scan', 'BAGNOTHING22')
            ->call('scan', $codes[0])
            ->assertSee('27001-0001: Art set')
            ->call('scan', $codes[1])
            ->assertSee('27002-0002: Art set')
            ->assertDontSee('27001-0001: Art set');
    }

    public function test_only_the_missing_wishes_are_listed_and_substituted(): void
    {
        $household = $this->household();
        [$returned, $damaged] = $this->wishes($household)->all();
        $this->receive($returned);
        $this->receive($damaged, needsReprint: true);

        Livewire::test(BagReady::class)
            ->call('scan', $this->printBagTag($household))
            ->assertDontSee('Art set')
            ->assertSee('Soccer ball')
            ->fillForm(['substituted' => [$damaged->id]])
            ->call('confirmSubstitutes')
            ->assertSee('This bag is ready');

        $this->assertFalse($returned->refresh()->isSubstituted());
        $this->assertTrue($damaged->refresh()->isSubstituted());
    }

    public function test_a_tag_that_comes_back_before_confirming_is_not_a_substitute(): void
    {
        $household = $this->household();
        [$first, $second] = $this->wishes($household)->all();

        $page = Livewire::test(BagReady::class)
            ->call('scan', $this->printBagTag($household))
            ->fillForm(['substituted' => [$first->id, $second->id]]);

        $this->receive($first);
        $page->set('data.substituted', [$second->id])->call('confirmSubstitutes')->assertSee('This bag is ready');

        $this->assertFalse($first->refresh()->isSubstituted());
        $this->assertTrue($second->refresh()->isSubstituted());
    }

    public function test_a_substituted_tag_is_not_reprinted_but_can_still_come_back(): void
    {
        $household = $this->household();
        [$damaged, $late] = $this->wishes($household)->all();
        $this->receive($damaged, needsReprint: true);
        $this->assertSame(1, Wish::needsReprint()->count());
        $this->assertSame(1, Wish::pending()->count());

        $household->markBagReady(auth()->user(), [$damaged->id, $late->id]);

        $this->assertSame(0, Wish::needsReprint()->count());
        $this->assertSame(0, Wish::pending()->count());
        $this->assertNull($damaged->refresh()->needsReprintStep());

        $this->receive($late->refresh());
        $this->assertNotNull($late->receivedStep());
        $this->assertTrue($late->isSubstituted());
        $this->assertTrue($household->refresh()->isBagReady());
    }

    public function test_an_unconfirmed_wish_stops_the_bag_whatever_the_page_sends(): void
    {
        $household = $this->household();
        $other = $this->wishes($this->household());

        $this->assertFalse($household->markBagReady(auth()->user(), $other->modelKeys()));
        $this->assertFalse($household->refresh()->isBagReady());
        $this->assertSame(0, Wish::substituted()->count());
    }

    public function test_a_bag_that_is_already_ready_says_so_and_keeps_its_first_mark(): void
    {
        $household = $this->household();
        $household->markBagReady(auth()->user(), $this->wishes($household)->modelKeys());
        $code = $this->printBagTag($household);

        $this->travelTo('2027-12-11 10:00');
        $this->actingAs(User::factory()->create(['name' => 'Alex Other'])->assignRole('Staff'));

        Livewire::test(BagReady::class)
            ->call('scan', $code)
            ->assertSee('already marked ready')
            ->assertSee('Sam Staff')
            ->assertSee('Soccer ball');

        $this->assertSame('2027-12-10', $household->refresh()->bag_ready_at->format('Y-m-d'));
    }

    public function test_a_mark_made_by_mistake_can_be_taken_back(): void
    {
        $household = $this->household();
        $household->markBagReady(auth()->user(), $this->wishes($household)->modelKeys());

        $page = Livewire::test(BagReady::class)
            ->call('scan', $code = $this->printBagTag($household))
            ->callAction('notReady')
            ->assertNotified('The bag is no longer marked ready');

        $this->assertFalse($household->refresh()->isBagReady());
        $this->assertSame(0, Wish::substituted()->count());

        $page->call('scan', $code)->assertSee('Some gifts are missing');
    }

    public function test_a_replaced_or_cancelled_bag_tag_marks_nothing(): void
    {
        $household = $this->household();
        $this->wishes($household)->each(fn (Wish $wish) => $this->receive($wish));
        $old = $this->printBagTag($household);
        $new = $this->printBagTag($household);

        Livewire::test(BagReady::class)
            ->call('scan', $old)
            ->assertSee('was replaced by a newer one')
            ->assertSee('27001');
        $this->assertFalse($household->refresh()->isBagReady());

        // Cancelling the newest printing makes the one before it count again.
        PrintRun::latest('id')->first()->cancel();

        Livewire::test(BagReady::class)->call('scan', $new)->assertSee('was cancelled');
        $this->assertFalse($household->refresh()->isBagReady());

        Livewire::test(BagReady::class)->call('scan', $old)->assertSee('This bag is ready');
        $this->assertTrue($household->refresh()->isBagReady());
    }

    public function test_other_codes_are_explained_and_mark_nothing(): void
    {
        $household = $this->household();
        $gift = $this->wishes($household)->first()->printRuns->first()->pivot->tag_code;
        PaperForm::createBatch(1);

        $lastYear = $this->household(ProgramYear::factory()->create(['year' => 2026]));

        Livewire::test(BagReady::class)
            ->call('scan', $gift)->assertSee('That is a gift tag')
            ->call('scan', PaperForm::sole()->code)->assertSee('That is an appointment card')
            ->call('scan', 'BAGNOTHING22')->assertSee('That is not a bag tag')
            ->call('scan', $this->printBagTag($lastYear))->assertSee('from 2026');

        $this->assertSame(0, Household::whereNotNull('bag_ready_at')->count());
    }

    public function test_bags_and_extra_items_are_counted_after_the_scan(): void
    {
        $household = $this->household();
        $this->wishes($household)->each(fn (Wish $wish) => $this->receive($wish));
        $code = $this->printBagTag($household);

        $page = Livewire::test(BagReady::class)
            ->call('scan', $code)
            ->assertSeeHtml('<strong>1 bag</strong>')
            ->call('changeItem', 'bag', 1)
            ->call('changeItem', 'bike', 1)
            ->assertSeeHtml('<strong>2 bags + bike</strong>')
            ->call('changeItem', 'bike', 1)
            ->call('changeItem', 'scooter', 1)
            ->call('changeItem', 'large_box', 1)
            ->assertSeeHtml('<strong>2 bags + 2 bikes + scooter + large box</strong>');

        // Scanning it again shows what was entered, and it can still be changed.
        $page->call('scan', $code)
            ->call('changeItem', 'scooter', -1)
            ->assertSeeHtml('<strong>2 bags + 2 bikes + large box</strong>');

        $page->callAction('notReady');
        $this->assertNull($household->refresh()->pickupItems());

        $page->call('scan', $code)->assertSeeHtml('<strong>1 bag</strong>');
    }

    public function test_counts_stay_within_their_limits_and_need_a_ready_bag(): void
    {
        $household = $this->household();
        $this->assertFalse($household->changePickupItem(PickupItem::Bike, 1));

        $household->markBagReady(auth()->user(), $this->wishes($household)->modelKeys());

        $this->assertFalse($household->changePickupItem(PickupItem::Bag, -1));
        $this->assertFalse($household->changePickupItem(PickupItem::Bike, -1));
        $this->assertFalse($household->changePickupItem(PickupItem::Bike, PickupItem::MOST + 1));
        $this->assertSame('1 bag', $household->refresh()->pickupItems());
    }

    public function test_an_unknown_item_is_refused(): void
    {
        $household = $this->household();
        $household->markBagReady(auth()->user(), $this->wishes($household)->modelKeys());

        Livewire::test(BagReady::class)
            ->call('scan', $this->printBagTag($household))
            ->call('changeItem', 'number', 1)
            ->assertNotFound();
    }

    public function test_it_needs_its_own_permission(): void
    {
        $this->get(BagReady::getUrl())->assertOk();

        $this->actingAs(User::factory()->create()->givePermissionTo('locations.view'));
        $this->get(BagReady::getUrl())->assertForbidden();
    }
}
