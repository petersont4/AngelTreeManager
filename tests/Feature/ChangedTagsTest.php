<?php

namespace Tests\Feature;

use App\Enums\TagStepType;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\Child;
use App\Models\Household;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use App\Models\Wish;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Tags whose child's details were changed after printing need a reprint, like marked ones. */
class ChangedTagsTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private Location $mall;

    private Location $bank;

    private Location $library;

    private Child $child;

    private Wish $art;

    private Wish $ball;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-11-25 10:00');
        $this->actingAs(User::factory()->create()->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);
        $this->bank = Location::factory()->create(['name' => 'Bank']);
        $this->library = Location::factory()->create(['name' => 'Library']);
        $this->year->locations()->attach([$this->mall->id, $this->bank->id, $this->library->id]);

        // Turns 7 while the tags are out.
        $household = Household::factory()->for($this->year)->create();
        $this->child = $household->children()->create([
            'first_name' => 'Ana', 'last_name' => 'Example', 'birthday' => '2020-12-01', 'gender' => 'girl',
            'shirt_size' => 'Youth S', 'pants_size' => '6X', 'shoe_size' => '12',
        ]);
        $this->art = $this->child->wishes()->create(['position' => 1, 'description' => 'Art set']);
        $this->ball = $this->child->wishes()->create(['position' => 2, 'description' => 'Soccer ball']);
        $household->forceFill(['completed_at' => now(), 'pickup_at' => '2027-12-18 09:00'])->save();

        $this->printTag($this->art, $this->mall);
        $this->printTag($this->ball, $this->bank);
        $this->travel(1)->hours();
    }

    private function printTag(Wish $wish, Location $location): PrintRun
    {
        return PrintRun::start($this->year, $location, auth()->user(), Wish::findMany([$wish->id]));
    }

    /** The Tags page, showing only what needs a reprint. */
    private function page(): Testable
    {
        return Livewire::test(ListTags::class)->filterTable('returned', 'needsReprint');
    }

    private function note(Wish $wish): ?string
    {
        return $wish->fresh()->reprintNote();
    }

    public function test_tags_that_match_the_record_are_not_listed(): void
    {
        $this->page()->assertCountTableRecords(0);
        Livewire::test(ListTags::class)->assertActionHasLabel('printPendingTags', 'Print Pending Tags (0)');

        // Details that are not on the tag don't matter.
        $this->child->update(['first_name' => 'Anna']);
        $this->page()->assertCountTableRecords(0);
    }

    public function test_changing_a_size_lists_both_tags_with_the_reason(): void
    {
        $this->child->update(['shirt_size' => 'Youth M', 'shoe_size' => '13']);

        $this->page()
            ->assertCanSeeTableRecords([$this->art, $this->ball], inOrder: true)
            ->assertTableColumnStateSet('returned', 'Changed, needs reprinted', $this->art)
            ->assertSee('Shirt: Youth S, now Youth M; Shoes: 12, now 13')
            ->assertDontSee('Pants:')
            ->filterTable('location', $this->bank->id)
            ->assertCanSeeTableRecords([$this->ball])
            ->assertCanNotSeeTableRecords([$this->art]);
        Livewire::test(ListTags::class)->assertActionHasLabel('printPendingTags', 'Print Pending Tags (2)');

        // Changing it back means the paper is right again.
        $this->child->update(['shirt_size' => 'Youth S', 'shoe_size' => '12']);
        $this->page()->assertCountTableRecords(0);
    }

    public function test_changing_a_wish_lists_only_its_own_tag(): void
    {
        $this->ball->update(['description' => 'Basketball']);

        $this->page()->assertCanSeeTableRecords([$this->ball])->assertCanNotSeeTableRecords([$this->art]);
        $this->assertSame('Wish: Soccer ball, now Basketball', $this->note($this->ball));
    }

    public function test_a_corrected_gender_or_age_counts_but_a_birthday_does_not(): void
    {
        $this->travelTo('2027-12-05 10:00');
        $this->assertSame(7, $this->child->fresh()->age);
        $this->page()->assertCountTableRecords(0);

        // Still 6 on the day it was printed, so the tag was right.
        $this->child->update(['birthday' => '2020-12-03']);
        $this->page()->assertCountTableRecords(0);

        $this->child->update(['birthday' => '2018-12-03', 'gender' => 'boy']);
        $this->page()->assertCountTableRecords(2);
        $this->assertSame('Gender: Girl, now Boy; Age: 6, now 8', $this->note($this->art));
    }

    public function test_reprinting_a_changed_tag_takes_it_off_the_list(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);

        $this->page()
            ->callAction(TestAction::make('print')->table($this->art), ['location_id' => $this->bank->id])
            ->assertHasFormErrors(['both_tags_are_fine']);

        // Nor back to where it was, unless staff say so.
        $this->page()
            ->selectTableRecords([$this->art->id])
            ->callAction(TestAction::make('printSelected')->table()->bulk(), ['location_id' => $this->mall->id])
            ->assertHasFormErrors(['same_location_is_fine']);

        $this->page()
            ->selectTableRecords([$this->art->id])
            ->callAction(TestAction::make('printSelected')->table()->bulk(), ['location_id' => $this->library->id])
            ->assertHasNoFormErrors()
            ->assertNotNotified();

        $this->page()->assertCanSeeTableRecords([$this->ball])->assertCanNotSeeTableRecords([$this->art]);
        $this->assertCount(2, $this->art->printRuns);
        $this->assertCount(2, $this->art->printRuns->map(fn (PrintRun $run) => $run->pivot->tag_code)->unique());

        // If that printing is cancelled, the old tag counts again.
        $this->art->printRuns->first()->cancel();
        $this->page()->assertCanSeeTableRecords([$this->art, $this->ball]);
    }

    public function test_a_tag_can_be_kept_as_it_is_until_something_else_changes(): void
    {
        $this->child->update(['shirt_size' => 'Youth Small']);

        $this->page()
            ->callAction(TestAction::make('keepPrintedTag')->table($this->art))
            ->assertNotified('The printed tag stays as it is')
            ->assertCanSeeTableRecords([$this->ball])
            ->assertCanNotSeeTableRecords([$this->art]);
        $this->assertDatabaseHas('print_run_wish', ['wish_id' => $this->art->id, 'accepted_by' => auth()->id()]);
        $this->assertDatabaseHas('print_run_wish', ['wish_id' => $this->ball->id, 'accepted_by' => null]);

        $this->child->update(['pants_size' => '7']);
        $this->page()->assertCanSeeTableRecords([$this->art, $this->ball]);
        $this->assertSame('Pants: 6X, now 7', $this->note($this->art));
    }

    public function test_a_tag_marked_in_receive_donations_is_listed_until_it_is_printed(): void
    {
        auth()->user()->update(['name' => 'Sam Staff']);
        $this->art->addStep(TagStepType::NeedsReprint, $this->art->printRuns->first(), auth()->user());

        $this->page()
            ->assertCanSeeTableRecords([$this->art])
            ->assertCanNotSeeTableRecords([$this->ball])
            ->assertTableColumnStateSet('returned', 'Needs reprinted', $this->art)
            ->assertSee('Sam Staff, Nov 25')
            ->assertActionHidden(TestAction::make('keepPrintedTag')->table($this->art));

        // Both reasons are shown when the record was changed too.
        $this->art->update(['description' => 'Paint set']);
        $this->assertSame(
            'Sam Staff, Nov 25; Wish: Art set, now Paint set',
            $this->note($this->art),
        );

        $this->page()
            ->callAction(TestAction::make('print')->table($this->art), ['location_id' => $this->library->id])
            ->assertHasNoFormErrors();
        $this->page()->assertCountTableRecords(0);
    }

    public function test_a_tag_marked_on_tags_not_returned_says_that_it_is_not_back(): void
    {
        auth()->user()->update(['name' => 'Sam Staff']);
        $this->assertTrue($this->art->requestReprint(auth()->user()));

        $this->page()
            ->assertCanSeeTableRecords([$this->art])
            ->assertCanNotSeeTableRecords([$this->ball])
            ->assertTableColumnStateSet('returned', 'Not back, needs reprinted', $this->art)
            ->assertSee('Sam Staff, Nov 25')
            ->assertActionHidden(TestAction::make('keepPrintedTag')->table($this->art));
    }

    public function test_a_substituted_tag_is_not_listed(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);
        $this->art->forceFill(['substituted_at' => now(), 'substituted_by' => auth()->id()])->save();

        $this->page()->assertCanSeeTableRecords([$this->ball])->assertCanNotSeeTableRecords([$this->art]);
    }

    public function test_a_gift_that_came_back_complete_is_not_listed(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);
        $this->art->addStep(TagStepType::Received, $this->art->printRuns->first(), auth()->user());

        $this->page()->assertCanSeeTableRecords([$this->ball])->assertCanNotSeeTableRecords([$this->art]);

        $this->art->cancelReceived();
        $this->page()->assertCanSeeTableRecords([$this->art, $this->ball]);
    }

    public function test_changed_tags_are_printed_with_the_pending_ones(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);

        // One tag was at the mall, and the other is still at the bank.
        $this->assertCount(0, Wish::pendingTagsFor($this->year, $this->mall));

        Livewire::test(ListTags::class)
            ->mountAction('printPendingTags')
            ->fillForm(['location_id' => $this->library->id, 'count' => 10])
            ->assertMountedActionModalSee('Can go to Library: 1 (0 not printed yet, 1 to reprint). The others need another location')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertActionHasLabel('printPendingTags', 'Print Pending Tags (1)');

        $this->assertTrue(PrintRun::latest('id')->first()->wishes->sole()->is($this->art));
    }

    public function test_changes_are_noticed_on_tags_printed_before_the_details_were_saved(): void
    {
        DB::table('print_run_wish')->update(['printed_details' => null]);
        (require database_path('migrations/2026_12_23_150000_fill_in_printed_details_of_earlier_tags.php'))->up();
        $this->page()->assertCountTableRecords(0);
        $this->assertEquals($this->art->tagDetails(), json_decode($this->art->printRuns->first()->pivot->printed_details, true));

        $this->child->update(['shirt_size' => 'Youth M']);
        $this->page()->assertCanSeeTableRecords([$this->art, $this->ball]);
    }

    public function test_earlier_years_need_no_reprints(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();

        $this->page()->filterTable('program_year_id', $this->year->id)->assertCountTableRecords(0);
        $this->assertNull($this->note($this->art));
    }

    public function test_only_people_who_print_tags_can_decide_that_no_reprint_is_needed(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);

        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Viewer')->givePermissionTo('tags.view')));
        $this->page()
            ->assertCanSeeTableRecords([$this->art])
            ->assertActionHidden(TestAction::make('keepPrintedTag')->table($this->art));
    }
}
