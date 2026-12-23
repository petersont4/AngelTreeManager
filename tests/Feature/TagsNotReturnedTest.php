<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TagStepType;
use App\Filament\Pages\TagsNotReturned;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\Household;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use App\Models\Wish;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TagsNotReturnedTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private Location $mall;

    private Location $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-11-25 10:00');
        $this->actingAs(User::factory()->create()->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);
        $this->bank = Location::factory()->create(['name' => 'Bank']);
    }

    private function wish(string $description, ?ProgramYear $year = null): Wish
    {
        $household = Household::factory()->for($year ?? $this->year)->create();
        $household->forceFill(['completed_at' => now()])->save();

        return $household->children()
            ->create(['first_name' => 'Secretname', 'last_name' => 'Secretname', 'birthday' => '2021-03-04'])
            ->wishes()->create(['position' => 1, 'description' => $description]);
    }

    private function print(Location $location, Wish ...$wishes): PrintRun
    {
        return PrintRun::start($this->year, $location, auth()->user(), Wish::findMany(array_column($wishes, 'id')));
    }

    public function test_tags_are_listed_under_their_location_with_a_total(): void
    {
        [$art, $ball, $doll] = [$this->wish('Art set'), $this->wish('Soccer ball'), $this->wish('Doll')];
        $unprinted = $this->wish('Puzzle');
        $this->print($this->mall, $art, $ball);
        $this->print($this->bank, $doll);

        Livewire::test(TagsNotReturned::class)
            // Locations in order of their name.
            ->assertCanSeeTableRecords([$doll, $art, $ball], inOrder: true)
            ->assertCanNotSeeTableRecords([$unprinted])
            ->assertSeeInOrder(['2027: 3 tags still out', 'Bank', '1 tag not returned', $doll->child->full_number, 'Doll', 'Nov 25, 2027', 'Mall', '2 tags not returned', 'Art set', 'Soccer ball'])
            ->assertDontSee('Secretname');
    }

    public function test_a_received_tag_leaves_the_list(): void
    {
        [$art, $ball] = [$this->wish('Art set'), $this->wish('Soccer ball')];
        $run = $this->print($this->mall, $art, $ball);
        $art->addStep(TagStepType::Received, $run, auth()->user());

        Livewire::test(TagsNotReturned::class)
            ->assertCanSeeTableRecords([$ball])
            ->assertCanNotSeeTableRecords([$art])
            ->assertSee('1 tag not returned');

        $art->cancelReceived();

        Livewire::test(TagsNotReturned::class)->assertCanSeeTableRecords([$art, $ball]);
    }

    public function test_a_tag_that_needs_a_reprint_is_off_the_list_until_the_reprint_goes_out(): void
    {
        $wish = $this->wish('Art set');
        $wish->addStep(TagStepType::NeedsReprint, $this->print($this->mall, $wish), auth()->user());

        Livewire::test(TagsNotReturned::class)->assertCanNotSeeTableRecords([$wish])->assertSee('No tags are out');

        $this->print($this->bank, $wish);

        Livewire::test(TagsNotReturned::class)->assertCanSeeTableRecords([$wish])->assertSee('2027: 1 tag still out');
    }

    public function test_a_substituted_tag_leaves_the_list(): void
    {
        [$art, $ball] = [$this->wish('Art set'), $this->wish('Soccer ball')];
        $this->print($this->mall, $art, $ball);
        $art->forceFill(['substituted_at' => now(), 'substituted_by' => auth()->id()])->save();

        Livewire::test(TagsNotReturned::class)
            ->assertCanSeeTableRecords([$ball])
            ->assertCanNotSeeTableRecords([$art])
            ->assertSee('1 tag not returned');
    }

    public function test_only_the_newest_printing_that_is_not_cancelled_counts(): void
    {
        $wish = $this->wish('Art set');
        $first = $this->print($this->mall, $wish);
        $this->travelTo('2027-12-02 10:00');
        $reprint = $this->print($this->bank, $wish);

        Livewire::test(TagsNotReturned::class)
            ->assertCountTableRecords(1)
            ->assertSee('Dec 2, 2027')
            ->assertDontSee('Nov 25, 2027')
            ->assertDontSee('Mall')
            ->filterTable('location', $this->bank->id)
            ->assertCanSeeTableRecords([$wish]);

        $reprint->cancel();

        Livewire::test(TagsNotReturned::class)->assertSee('Mall')->assertSee('Nov 25, 2027')->assertDontSee('Bank');

        $first->cancel();

        Livewire::test(TagsNotReturned::class)->assertCountTableRecords(0);
    }

    public function test_search_and_filter_narrow_the_list_but_not_the_totals(): void
    {
        [$art, $ball, $doll] = [$this->wish('Art set'), $this->wish('Soccer ball'), $this->wish('Doll')];
        $this->print($this->mall, $art, $ball);
        $this->print($this->bank, $doll);

        Livewire::test(TagsNotReturned::class)
            ->searchTable('art')
            ->assertCanSeeTableRecords([$art])
            ->assertCanNotSeeTableRecords([$ball, $doll])
            ->assertSee('2 tags not returned')
            ->searchTable()
            ->filterTable('location', $this->mall->id)
            ->assertCanSeeTableRecords([$art, $ball])
            ->assertCanNotSeeTableRecords([$doll]);
    }

    public function test_only_the_current_year_is_listed(): void
    {
        $earlier = ProgramYear::factory()->create(['year' => 2026]);
        $old = $this->wish('Art set', $earlier);
        PrintRun::start($earlier, $this->mall, auth()->user(), Wish::findMany([$old->id]));

        Livewire::test(TagsNotReturned::class)->assertCanNotSeeTableRecords([$old])->assertSee('2027: 0 tags still out');

        ProgramYear::query()->update(['is_current' => false]);

        Livewire::test(TagsNotReturned::class)->assertCountTableRecords(0);
    }

    public function test_a_tag_can_be_marked_for_reprint(): void
    {
        [$art, $ball] = [$this->wish('Art set'), $this->wish('Soccer ball')];
        $run = $this->print($this->mall, $art, $ball);

        Livewire::test(TagsNotReturned::class)
            ->assertSee('2 tags not returned')
            ->callTableAction('requestReprint', $art)
            ->assertNotified('1 tag marked for reprint')
            ->assertCanNotSeeTableRecords([$art])
            ->assertCanSeeTableRecords([$ball])
            ->assertSee('1 tag not returned');

        // It says who asked and when, and not that the tag came back.
        $step = $art->steps()->sole();
        $this->assertSame(TagStepType::ReprintRequested, $step->step);
        $this->assertTrue($step->user->is(auth()->user()));
        $this->assertTrue($step->printRun->is($run));
        Livewire::test(ListTags::class)
            ->assertTableColumnStateSet('returned', 'Not back, needs reprinted', $art)
            ->filterTable('returned', 'needsReprint')
            ->assertCanSeeTableRecords([$art])
            ->assertCanNotSeeTableRecords([$ball]);

        // It is pending, for another location than before.
        $this->year->locations()->attach([$this->mall->id, $this->bank->id]);
        $this->assertCount(0, Wish::pendingTagsFor($this->year, $this->mall));
        $this->assertTrue(Wish::pendingTagsFor($this->year, $this->bank)->sole()->is($art));

        $this->print($this->bank, $art);
        Livewire::test(TagsNotReturned::class)->assertCanSeeTableRecords([$art, $ball]);
    }

    public function test_several_tags_can_be_marked_for_reprint(): void
    {
        [$art, $ball, $doll] = [$this->wish('Art set'), $this->wish('Soccer ball'), $this->wish('Doll')];
        $this->print($this->mall, $art, $ball, $doll);

        Livewire::test(TagsNotReturned::class)
            ->callTableBulkAction('requestReprints', [$art, $ball])
            ->assertNotified('2 tags marked for reprint')
            ->assertCanSeeTableRecords([$doll])
            ->assertCanNotSeeTableRecords([$art, $ball]);

        $this->assertSame(2, Wish::query()->needsReprint()->count());
    }

    public function test_all_tags_of_one_location_can_be_selected(): void
    {
        [$art, $ball, $doll] = [$this->wish('Art set'), $this->wish('Soccer ball'), $this->wish('Doll')];
        $this->print($this->mall, $art, $ball);
        $this->print($this->bank, $doll);

        $page = Livewire::test(TagsNotReturned::class)->instance();

        $this->assertEqualsCanonicalizing([$art->id, $ball->id], $page->getGroupedSelectableTableRecordKeys((string) $this->mall->id));
        $this->assertEquals([$doll->id], $page->getGroupedSelectableTableRecordKeys((string) $this->bank->id));
    }

    public function test_a_tag_that_is_no_longer_out_is_not_marked(): void
    {
        $wish = $this->wish('Art set');
        $wish->addStep(TagStepType::Received, $this->print($this->mall, $wish), auth()->user());

        $this->assertFalse($wish->requestReprint(auth()->user()));
        $this->assertSame(TagStepType::Received, $wish->steps()->sole()->step);
    }

    public function test_seeing_tags_is_not_enough_to_mark_them(): void
    {
        $wish = $this->wish('Art set');
        $this->print($this->mall, $wish);

        foreach ([[Permission::ViewTags, false], [Permission::PrintTags, true]] as [$permission, $allowed]) {
            $this->actingAs(User::factory()->create()->givePermissionTo($permission));
            $page = Livewire::test(TagsNotReturned::class)->assertCanSeeTableRecords([$wish]);
            $allowed
                ? $page->assertTableActionVisible('requestReprint', $wish)
                : $page->assertTableActionHidden('requestReprint', $wish);
        }
    }

    public function test_it_is_open_to_people_who_can_see_tags(): void
    {
        $this->get(TagsNotReturned::getUrl())->assertOk();

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        $this->get(TagsNotReturned::getUrl())->assertForbidden();
    }
}
