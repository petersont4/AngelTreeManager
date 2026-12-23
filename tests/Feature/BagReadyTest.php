<?php

namespace Tests\Feature;

use App\Enums\TagStepType;
use App\Filament\Pages\BagReady;
use App\Models\Family;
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

    /** A family with one child and two printed gift tags. */
    private function family(?ProgramYear $year = null): Family
    {
        $family = Family::factory()->for($year ?? $this->year)->create(['guardian_first_name' => 'Secretname']);
        $child = $family->children()->create([
            'first_name' => 'Secretname', 'last_name' => 'Secretname', 'birthday' => '2021-03-04', 'gender' => 'girl',
            'shirt_size' => 'Youth S', 'pants_size' => '6X', 'shoe_size' => '12',
        ]);
        $child->wishes()->create(['position' => 1, 'description' => 'Art set']);
        $child->wishes()->create(['position' => 2, 'description' => 'Soccer ball']);
        $family->forceFill(['completed_at' => now(), 'pickup_at' => '2027-12-18 09:00'])->save();

        PrintRun::start($family->programYear, $this->mall, auth()->user(), $this->wishes($family));

        return $family;
    }

    /** @return Collection<int, Wish> */
    private function wishes(Family $family): Collection
    {
        return Wish::query()->whereIn('child_id', $family->children()->pluck('id'))->orderBy('position')->get();
    }

    private function receive(Wish $wish, bool $needsReprint = false): void
    {
        $wish->addStep($needsReprint ? TagStepType::NeedsReprint : TagStepType::Received, $wish->printRuns->first(), auth()->user());
    }

    private function printBagTag(Family $family): string
    {
        PrintRun::startBags($family->programYear, auth()->user(), new Collection([$family]));

        return $family->currentBagCode();
    }

    public function test_a_bag_with_every_gift_is_marked_ready(): void
    {
        $family = $this->family();
        $this->wishes($family)->each(fn (Wish $wish) => $this->receive($wish));

        Livewire::test(BagReady::class)
            ->call('scan', Barcode::readable($this->printBagTag($family)))
            ->assertSee('This bag is ready')
            ->assertSee('27001')
            ->assertDontSee('Secretname');

        $family->refresh();
        $this->assertTrue($family->isBagReady());
        $this->assertSame('2027-12-10 10:00', $family->bag_ready_at->format('Y-m-d H:i'));
        $this->assertSame('Sam Staff', $family->bagReadyBy->name);
        $this->assertSame(0, Wish::substituted()->count());
    }

    public function test_missing_wishes_have_to_be_confirmed_one_by_one(): void
    {
        $family = $this->family();
        [$first, $second] = $this->wishes($family)->all();

        $page = Livewire::test(BagReady::class)
            ->call('scan', $this->printBagTag($family))
            ->assertSee('Some gifts are missing')
            ->assertSee('27001-0001: Art set')
            ->assertSee('27001-0001: Soccer ball')
            ->call('confirmSubstitutes')
            ->assertHasFormErrors(['substituted'])
            ->fillForm(['substituted' => [$first->id]])
            ->call('confirmSubstitutes')
            ->assertHasFormErrors(['substituted']);

        $this->assertFalse($family->refresh()->isBagReady());
        $this->assertSame(0, Wish::substituted()->count());

        $page->fillForm(['substituted' => [$first->id, $second->id]])
            ->call('confirmSubstitutes')
            ->assertHasNoFormErrors()
            ->assertSee('This bag is ready');

        $this->assertTrue($family->refresh()->isBagReady());
        $this->assertTrue($second->refresh()->isSubstituted());
        $this->assertSame('Sam Staff', $second->substitutedBy->name);
        $this->assertSame('2027-12-10 10:00', $second->substituted_at->format('Y-m-d H:i'));
    }

    public function test_the_next_bag_lists_its_own_missing_wishes(): void
    {
        $codes = [$this->printBagTag($this->family()), $this->printBagTag($this->family())];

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
        $family = $this->family();
        [$returned, $damaged] = $this->wishes($family)->all();
        $this->receive($returned);
        $this->receive($damaged, needsReprint: true);

        Livewire::test(BagReady::class)
            ->call('scan', $this->printBagTag($family))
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
        $family = $this->family();
        [$first, $second] = $this->wishes($family)->all();

        $page = Livewire::test(BagReady::class)
            ->call('scan', $this->printBagTag($family))
            ->fillForm(['substituted' => [$first->id, $second->id]]);

        $this->receive($first);
        $page->set('data.substituted', [$second->id])->call('confirmSubstitutes')->assertSee('This bag is ready');

        $this->assertFalse($first->refresh()->isSubstituted());
        $this->assertTrue($second->refresh()->isSubstituted());
    }

    public function test_a_substituted_tag_is_not_reprinted_but_can_still_come_back(): void
    {
        $family = $this->family();
        [$damaged, $late] = $this->wishes($family)->all();
        $this->receive($damaged, needsReprint: true);
        $this->assertSame(1, Wish::needsReprint()->count());
        $this->assertSame(1, Wish::pending()->count());

        $family->markBagReady(auth()->user(), [$damaged->id, $late->id]);

        $this->assertSame(0, Wish::needsReprint()->count());
        $this->assertSame(0, Wish::pending()->count());
        $this->assertNull($damaged->refresh()->needsReprintStep());

        $this->receive($late->refresh());
        $this->assertNotNull($late->receivedStep());
        $this->assertTrue($late->isSubstituted());
        $this->assertTrue($family->refresh()->isBagReady());
    }

    public function test_an_unconfirmed_wish_stops_the_bag_whatever_the_page_sends(): void
    {
        $family = $this->family();
        $other = $this->wishes($this->family());

        $this->assertFalse($family->markBagReady(auth()->user(), $other->modelKeys()));
        $this->assertFalse($family->refresh()->isBagReady());
        $this->assertSame(0, Wish::substituted()->count());
    }

    public function test_a_bag_that_is_already_ready_says_so_and_keeps_its_first_mark(): void
    {
        $family = $this->family();
        $family->markBagReady(auth()->user(), $this->wishes($family)->modelKeys());
        $code = $this->printBagTag($family);

        $this->travelTo('2027-12-11 10:00');
        $this->actingAs(User::factory()->create(['name' => 'Alex Other'])->assignRole('Staff'));

        Livewire::test(BagReady::class)
            ->call('scan', $code)
            ->assertSee('already marked ready')
            ->assertSee('Sam Staff')
            ->assertSee('Soccer ball');

        $this->assertSame('2027-12-10', $family->refresh()->bag_ready_at->format('Y-m-d'));
    }

    public function test_a_mark_made_by_mistake_can_be_taken_back(): void
    {
        $family = $this->family();
        $family->markBagReady(auth()->user(), $this->wishes($family)->modelKeys());

        $page = Livewire::test(BagReady::class)
            ->call('scan', $code = $this->printBagTag($family))
            ->callAction('notReady')
            ->assertNotified('The bag is no longer marked ready');

        $this->assertFalse($family->refresh()->isBagReady());
        $this->assertSame(0, Wish::substituted()->count());

        $page->call('scan', $code)->assertSee('Some gifts are missing');
    }

    public function test_a_replaced_or_cancelled_bag_tag_marks_nothing(): void
    {
        $family = $this->family();
        $this->wishes($family)->each(fn (Wish $wish) => $this->receive($wish));
        $old = $this->printBagTag($family);
        $new = $this->printBagTag($family);

        Livewire::test(BagReady::class)
            ->call('scan', $old)
            ->assertSee('was replaced by a newer one')
            ->assertSee('27001');
        $this->assertFalse($family->refresh()->isBagReady());

        // Cancelling the newest printing makes the one before it count again.
        PrintRun::latest('id')->first()->cancel();

        Livewire::test(BagReady::class)->call('scan', $new)->assertSee('was cancelled');
        $this->assertFalse($family->refresh()->isBagReady());

        Livewire::test(BagReady::class)->call('scan', $old)->assertSee('This bag is ready');
        $this->assertTrue($family->refresh()->isBagReady());
    }

    public function test_other_codes_are_explained_and_mark_nothing(): void
    {
        $family = $this->family();
        $gift = $this->wishes($family)->first()->printRuns->first()->pivot->tag_code;
        PaperForm::createBatch(1);

        $lastYear = $this->family(ProgramYear::factory()->create(['year' => 2026]));

        Livewire::test(BagReady::class)
            ->call('scan', $gift)->assertSee('That is a gift tag')
            ->call('scan', PaperForm::sole()->code)->assertSee('That is an appointment card')
            ->call('scan', 'BAGNOTHING22')->assertSee('That is not a bag tag')
            ->call('scan', $this->printBagTag($lastYear))->assertSee('from 2026');

        $this->assertSame(0, Family::whereNotNull('bag_ready_at')->count());
    }

    public function test_it_needs_its_own_permission(): void
    {
        $this->get(BagReady::getUrl())->assertOk();

        $this->actingAs(User::factory()->create()->givePermissionTo('locations.view'));
        $this->get(BagReady::getUrl())->assertForbidden();
    }
}
