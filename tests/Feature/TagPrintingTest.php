<?php

namespace Tests\Feature;

use App\Enums\TagStepType;
use App\Filament\OpenPrintRun;
use App\Filament\Resources\Households\Pages\EditHousehold;
use App\Filament\Resources\Households\Pages\ListHouseholds;
use App\Filament\Resources\Households\Pages\ViewHousehold;
use App\Filament\Resources\PrintRuns\Pages\ListPrintRuns;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\Child;
use App\Models\Household;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\TagLayout;
use App\Models\User;
use App\Models\Wish;
use App\Support\Barcode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\TestCase;

class TagPrintingTest extends TestCase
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
        $this->actingAs(User::factory()->create(['name' => 'Sam Staff'])->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);
        $this->bank = Location::factory()->create(['name' => 'Bank']);
        $this->year->locations()->attach([$this->mall->id, $this->bank->id]);
    }

    private function household(int $children = 1, bool $finished = true, ?ProgramYear $year = null): Household
    {
        $household = Household::factory()->for($year ?? $this->year)->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example']);

        foreach (range(1, $children) as $number) {
            $child = $household->children()->create([
                'first_name' => 'Secretname', 'last_name' => 'Secretname', 'birthday' => '2021-03-04', 'gender' => 'girl',
                'shirt_size' => 'Youth S', 'pants_size' => '6X', 'shoe_size' => '12',
            ]);
            $child->wishes()->create(['position' => 1, 'description' => 'Art set']);
            $child->wishes()->create(['position' => 2, 'description' => 'Soccer ball']);
        }

        if ($finished) {
            $household->forceFill(['completed_at' => now(), 'pickup_at' => '2027-12-18 09:00'])->save();
        }

        return $household;
    }

    private function printNew(Location $location, int $count): ?PrintRun
    {
        $before = PrintRun::max('id');

        Livewire::test(ListTags::class)->callAction('printPendingTags', ['location_id' => $location->id, 'count' => $count]);

        return PrintRun::query()->where('id', '>', $before ?? 0)->first();
    }

    /** The tab is opened by the browser, which only shows a notification when it blocks the tab. */
    private function openInNewTab(PrintRun $run): string
    {
        $script = OpenPrintRun::script($run);
        $this->assertStringStartsWith('window.open('.Js::from(route('filament.admin.print-runs.sheets', $run)).", '_blank') || new FilamentNotification()", $script);

        return $script;
    }

    public function test_every_printed_tag_gets_its_own_random_code(): void
    {
        $wishes = $this->household(3)->children->flatMap->wishes;
        $this->printNew($this->mall, 3);
        PrintRun::start($this->year, $this->bank, auth()->user(), Wish::findMany($wishes->pluck('id')));

        $codes = DB::table('print_run_wish')->pluck('tag_code');
        $this->assertCount(9, $codes->unique());
        $codes->each(fn (string $code) => $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{8}$/', $code));
    }

    public function test_new_tags_are_printed_and_logged(): void
    {
        $this->household(4);

        Livewire::test(ListTags::class)
            ->callAction('printPendingTags', ['location_id' => $this->mall->id, 'count' => 3])
            ->assertHasNoFormErrors()
            ->assertNotNotified()
            ->assertJs($this->openInNewTab(PrintRun::latest('id')->first()));

        $run = PrintRun::sole();
        $this->assertTrue($run->location->is($this->mall));
        $this->assertSame('Sam Staff', $run->user->name);
        $this->assertSame('2027-11-25 10:00', $run->created_at->format('Y-m-d H:i'));
        $this->assertSame([1, 2, 3], $run->wishes->map(fn (Wish $wish) => $wish->child->number)->sort()->values()->all());
        $this->assertSame([1], $run->wishes->pluck('position')->unique()->all());
    }

    public function test_new_tags_never_put_both_of_a_childs_tags_at_one_location(): void
    {
        $this->household(4);

        $this->assertCount(4, $this->printNew($this->mall, 100)->wishes);
        $this->assertNull($this->printNew($this->mall, 100));

        $second = $this->printNew($this->bank, 100);
        $this->assertCount(4, $second->wishes);
        $this->assertSame([2], $second->wishes->pluck('position')->unique()->all());
        $this->assertSame(0, Wish::doesntHave('printRuns')->count());
    }

    public function test_tags_marked_as_needing_a_reprint_are_pending_and_come_first(): void
    {
        $this->household(2);
        $run = $this->printNew($this->mall, 100);
        $this->printNew($this->bank, 100);
        [, $marked] = $run->wishes->sortBy('id')->values()->all();
        $old = $marked->printRuns->first()->pivot->tag_code;
        $marked->addStep(TagStepType::NeedsReprint, $run, auth()->user());
        $new = $this->household()->children->sole()->wishes->first();

        // The marked tag came from the mall, and the child's other tag is at the bank.
        $this->assertSame([$new->id], Wish::pendingTagsFor($this->year, $this->mall)->modelKeys());
        $this->assertSame([$new->id], Wish::pendingTagsFor($this->year, $this->bank)->modelKeys());
        $school = Location::factory()->create(['name' => 'School']);
        $this->year->locations()->attach($school);

        // Counts every pending tag: the marked one, and both of the new child's.
        Livewire::test(ListTags::class)
            ->assertActionHasLabel('printPendingTags', 'Print Pending Tags (3)')
            ->mountAction('printPendingTags')
            ->fillForm(['location_id' => $this->mall->id, 'count' => 1])
            ->assertMountedActionModalSee('Can go to Mall: 1 (1 not printed yet, 0 to reprint). The others need another location')
            ->fillForm(['location_id' => $school->id])
            ->assertMountedActionModalSee('Can go to School: 2 (1 not printed yet, 1 to reprint).');

        $reprint = $this->printNew($school, 1);
        $this->assertTrue($reprint->wishes->sole()->is($marked));
        $this->assertNotSame($old, $reprint->wishes->sole()->pivot->tag_code);
        $this->assertNull($marked->fresh()->needsReprintStep());
        $this->assertSame([$new->id], Wish::pendingTagsFor($this->year, $school)->modelKeys());

        // Once the gift is back, there is nothing left to print.
        $marked->fresh()->addStep(TagStepType::NeedsReprint, $reprint, auth()->user());
        $marked->fresh()->addStep(TagStepType::Received, $reprint, auth()->user());
        $this->assertSame([$new->id], Wish::pendingTagsFor($this->year, $this->mall)->modelKeys());
    }

    public function test_a_tag_that_came_back_does_not_keep_the_other_one_away(): void
    {
        [$first, $second] = $this->household()->children->sole()->wishes->all();
        $run = $this->printNew($this->mall, 1);
        $print = fn () => Livewire::test(ListTags::class)
            ->mountAction(TestAction::make('print')->table($second))
            ->fillForm(['location_id' => $this->mall->id]);

        $this->assertCount(0, Wish::pendingTagsFor($this->year, $this->mall));
        $print()->assertFormFieldIsVisible('both_tags_are_fine');

        $first->addStep(TagStepType::Received, $run, auth()->user());

        $this->assertSame([$second->id], Wish::pendingTagsFor($this->year, $this->mall)->modelKeys());
        $print()->assertFormFieldIsHidden('both_tags_are_fine');
    }

    public function test_only_finished_registrations_from_this_year_have_new_tags(): void
    {
        $this->household(finished: false);
        $this->household(year: ProgramYear::factory()->create(['year' => 2026]));

        $this->assertNull($this->printNew($this->mall, 100));

        $wish = $this->household()->children->sole()->wishes->first();
        $this->assertTrue($this->printNew($this->mall, 100)->wishes->sole()->is($wish));
    }

    public function test_tags_only_go_to_active_locations_of_the_year_that_put_out_tags(): void
    {
        $this->household();
        $office = Location::factory()->create(['displays_tags' => false]);
        $closed = Location::factory()->create(['is_active' => false]);
        $this->year->locations()->attach([$office->id, $closed->id]);
        $elsewhere = Location::factory()->create();

        foreach ([$office, $closed, $elsewhere] as $location) {
            Livewire::test(ListTags::class)
                ->callAction('printPendingTags', ['location_id' => $location->id, 'count' => 1])
                ->assertHasFormErrors(['location_id']);
        }

        $this->assertSame(0, PrintRun::count());
    }

    public function test_a_tag_can_be_reprinted_for_another_location(): void
    {
        $wish = $this->household()->children->sole()->wishes->first();
        $this->printNew($this->mall, 1);

        $this->travel(1)->days();
        Livewire::test(ListTags::class)
            ->callAction(TestAction::make('print')->table($wish), ['location_id' => $this->bank->id])
            ->assertHasNoFormErrors()
            ->assertNotNotified()
            ->assertJs($this->openInNewTab(PrintRun::latest('id')->first()));

        $this->assertSame(['Bank', 'Mall'], $wish->printRuns->map(fn (PrintRun $run) => $run->location->name)->all());

        Livewire::test(ListTags::class)
            ->assertTableColumnStateSet('prints', '2 times', $wish)
            ->assertTableColumnStateSet('location', 'Bank', $wish)
            ->mountAction(TestAction::make('log')->table($wish))
            ->assertMountedActionModalSee('Nov 25, 2027, 10:00 AM: printed by Sam Staff for Mall')
            ->assertMountedActionModalSee('Nov 26, 2027, 10:00 AM: printed by Sam Staff for Bank');

        // The reprint has a new barcode, and both codes lead to the tag.
        [$new, $old] = $wish->printRuns->map(fn (PrintRun $run) => Barcode::readable($run->pivot->tag_code))->all();
        $this->assertNotSame($old, $new);
        $this->get('/print-log/'.PrintRun::max('id').'/sheets')->assertSee($new)->assertDontSee($old);
        Livewire::test(ListTags::class)->searchTable($old)->assertCanSeeTableRecords([$wish]);
        Livewire::test(ListTags::class)->searchTable($new)->assertCanSeeTableRecords([$wish]);

        // The list goes by where the newest print went.
        Livewire::test(ListTags::class)->filterTable('location', $this->bank->id)->assertCanSeeTableRecords([$wish]);
        Livewire::test(ListTags::class)->filterTable('location', $this->mall->id)->assertCanNotSeeTableRecords([$wish]);
    }

    /** The "Reprint tag" button next to a wish on the household's page. A hidden one is not part of the page, so it does not exist. */
    private function reprintButton(Wish $wish): TestAction
    {
        return TestAction::make('reprintTag')->schemaComponent(
            "children.record-{$wish->child_id}.wishes.record-{$wish->id}.description",
        );
    }

    public function test_a_tag_is_reprinted_from_the_household_page(): void
    {
        $household = $this->household(2);
        $this->printNew($this->mall, 2);
        [$printed, $notPrinted] = $household->children->last()->wishes->all();

        Livewire::test(ViewHousehold::class, ['record' => $household->id])
            ->assertActionDoesNotExist($this->reprintButton($notPrinted))
            ->mountAction($this->reprintButton($printed))
            // It should not go back to the location it was at, so nothing is chosen beforehand.
            ->assertSchemaStateSet(['location_id' => null])
            ->callMountedAction()
            ->assertHasFormErrors(['location_id' => 'required'])
            ->fillForm(['location_id' => $this->bank->id])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotNotified()
            ->assertJs($this->openInNewTab(PrintRun::latest('id')->first()));

        $run = PrintRun::latest('id')->first();
        $this->assertSame(2, PrintRun::count());
        $this->assertTrue($run->location->is($this->bank));
        $this->assertSame([$printed->id], $run->wishes->modelKeys());
        $this->assertCount(2, $printed->printRuns->pluck('pivot.tag_code')->unique());

        // The usual question when the child's other tag is at the chosen location.
        $market = Location::factory()->create(['name' => 'Market']);
        $this->year->locations()->attach($market);
        PrintRun::start($this->year, $market, auth()->user(), Wish::findMany([$notPrinted->id]));
        Livewire::test(ViewHousehold::class, ['record' => $household->id])
            ->callAction($this->reprintButton($printed), ['location_id' => $market->id])
            ->assertHasFormErrors(['both_tags_are_fine']);
        $this->assertSame(3, PrintRun::count());
    }

    public function test_a_changed_tag_reprinted_from_the_household_page_goes_elsewhere_and_is_no_longer_pending(): void
    {
        $household = $this->household();
        $wish = $household->children->sole()->wishes->first();
        $this->printNew($this->mall, 1);
        $wish->update(['description' => 'Paint set']);
        $isPending = fn () => Wish::query()->pending()->whereKey($wish->id)->exists();
        $this->assertTrue($isPending());

        $page = Livewire::test(ViewHousehold::class, ['record' => $household->id])
            ->callAction($this->reprintButton($wish), ['location_id' => $this->mall->id])
            ->assertHasFormErrors(['same_location_is_fine'])
            ->assertMountedActionModalSee('A reprint should go to a different location.');
        $this->assertSame(1, PrintRun::count());

        $page->fillForm(['location_id' => $this->bank->id])->callMountedAction()->assertHasNoFormErrors();
        $this->assertFalse($isPending());
    }

    public function test_the_reprint_button_is_only_for_people_who_print_tags_and_only_this_year(): void
    {
        $household = $this->household();
        $wish = $household->children->sole()->wishes->first();
        $this->printNew($this->mall, 1);
        $this->get("/households/{$household->id}")->assertSee('Reprint tag');
        $this->get("/households/{$household->id}/edit")->assertOk()->assertDontSee('Reprint tag');

        $staff = auth()->user();
        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Interviewer')->givePermissionTo('households.view')));
        Livewire::test(ViewHousehold::class, ['record' => $household->id])->assertActionDoesNotExist($this->reprintButton($wish));

        $this->actingAs($staff);
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();
        Livewire::test(ViewHousehold::class, ['record' => $household->id])->assertActionDoesNotExist($this->reprintButton($wish));
    }

    public function test_choosing_both_tags_for_one_location_needs_a_confirmation(): void
    {
        $wishes = $this->household()->children->sole()->wishes;
        $print = TestAction::make('printSelected')->table()->bulk();

        Livewire::test(ListTags::class)
            ->selectTableRecords($wishes->modelKeys())
            ->callAction($print, ['location_id' => $this->mall->id])
            ->assertHasFormErrors(['both_tags_are_fine'])
            ->assertMountedActionModalSee('27001-0001');
        $this->assertSame(0, PrintRun::count());

        Livewire::test(ListTags::class)
            ->selectTableRecords($wishes->modelKeys())
            ->mountAction($print)
            ->fillForm(['location_id' => $this->mall->id])
            ->fillForm(['both_tags_are_fine' => true])
            ->callMountedAction()
            ->assertHasNoFormErrors();
        $this->assertCount(2, PrintRun::sole()->wishes);
    }

    public function test_sending_a_tag_where_the_other_one_already_is_needs_a_confirmation(): void
    {
        [$first, $second] = $this->household()->children->sole()->wishes->all();
        $this->printNew($this->mall, 1);

        Livewire::test(ListTags::class)
            ->callAction(TestAction::make('print')->table($second), ['location_id' => $this->mall->id])
            ->assertHasFormErrors(['both_tags_are_fine']);

        // For the one that is there already, only the location itself is the problem.
        Livewire::test(ListTags::class)
            ->callAction(TestAction::make('print')->table($first), ['location_id' => $this->mall->id])
            ->assertHasFormErrors(['same_location_is_fine'])
            ->assertHasNoFormErrors(['both_tags_are_fine']);
    }

    public function test_a_reprint_only_goes_back_to_the_same_location_after_a_confirmation(): void
    {
        $this->household(2);
        $wishes = $this->printNew($this->mall, 2)->wishes;
        $print = TestAction::make('printSelected')->table()->bulk();

        $page = Livewire::test(ListTags::class)
            ->selectTableRecords($wishes->modelKeys())
            ->mountAction($print)
            ->fillForm(['location_id' => $this->mall->id])
            ->assertMountedActionModalSee('Already sent to Mall last time: 27001-0001 (Art set), 27001-0002 (Art set).')
            ->callMountedAction()
            ->assertHasFormErrors(['same_location_is_fine']);
        $this->assertSame(1, PrintRun::count());

        $page->fillForm(['same_location_is_fine' => true])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(2, PrintRun::count());

        // Another location needs no confirmation. After that, the mall is fine again.
        foreach ([$this->bank, $this->mall] as $location) {
            Livewire::test(ListTags::class)
                ->selectTableRecords($wishes->modelKeys())
                ->callAction($print, ['location_id' => $location->id])
                ->assertHasNoFormErrors();
        }
    }

    public function test_a_childs_two_tags_are_never_on_the_same_sheet(): void
    {
        foreach ([1, 2, 3, 4, 5] as $children) {
            $wishes = $this->household($children)->children->flatMap->wishes;
            $run = PrintRun::start($this->year, $this->mall, auth()->user(), Wish::findMany($wishes->pluck('id')));
            $sheets = $run->sheets();

            $this->assertSame($children * 2, array_sum(array_map(count(...), $sheets)));
            $this->assertCount(max(2, (int) ceil($children * 2 / 3)), $sheets);

            foreach ($sheets as $sheet) {
                $this->assertLessThanOrEqual(3, count($sheet));
                $this->assertSame(array_column($sheet, 'child_id'), array_unique(array_column($sheet, 'child_id')));
            }
        }
    }

    public function test_the_sheet_shows_what_donors_need_and_nothing_private(): void
    {
        $wish = $this->household()->children->sole()->wishes->first();
        $wish->update(['description' => '<b>Art</b> set']);
        $run = $this->printNew($this->mall, 1);

        $this->get("/print-log/{$run->id}/sheets")
            ->assertOk()
            ->assertSeeInOrder(['27001-0001', 'Girl, age 6', 'Youth S', '6X', '12', '<b>Art</b> set', '<svg'])
            ->assertSee(Barcode::readable($run->wishes->sole()->pivot->tag_code))
            ->assertDontSee('Soccer ball')
            ->assertDontSee('Secretname')
            ->assertDontSee('Maria');

        $this->assertSame(1, PrintRun::count());
    }

    public function test_the_tag_shows_an_age_worked_out_from_the_birthday(): void
    {
        $child = $this->household()->children->sole();
        $run = $this->printNew($this->mall, 1);

        foreach (['2027-02-01' => 'Girl, under 1', '2020-11-24' => 'Girl, age 7'] as $birthday => $text) {
            $child->update(['birthday' => $birthday]);
            $this->get("/print-log/{$run->id}/sheets")->assertSee($text)->assertDontSee($birthday);
        }

        // Households finished before birthdays were asked for have none.
        $child->update(['birthday' => null]);
        $this->get("/print-log/{$run->id}/sheets")->assertOk()->assertSee('Girl')->assertDontSee('age 7');
    }

    public function test_a_cancelled_run_stays_in_the_log_but_no_longer_counts(): void
    {
        $wish = $this->household()->children->sole()->wishes->first();
        $run = $this->printNew($this->mall, 1);

        Livewire::test(ListPrintRuns::class)
            ->callAction(TestAction::make('cancel')->table($run))
            ->assertCanSeeTableRecords([$run])
            ->assertActionHidden(TestAction::make('sheets')->table($run->fresh()));

        $this->get("/print-log/{$run->id}/sheets")->assertForbidden();
        $this->assertCount(0, $wish->printRuns);
        $this->assertTrue($this->printNew($this->bank, 1)->wishes->sole()->is($wish));
    }

    public function test_tags_are_found_by_number_wish_or_code(): void
    {
        $this->household();
        [$art, $ball] = $this->household()->children->sole()->wishes->all();
        $others = Wish::whereKeyNot([$art->id, $ball->id])->get();

        foreach (['27002', '27002-0002'] as $search) {
            Livewire::test(ListTags::class)->searchTable($search)
                ->assertCanSeeTableRecords([$art, $ball])
                ->assertCanNotSeeTableRecords($others);
        }

        Livewire::test(ListTags::class)->searchTable('soccer')->assertCanSeeTableRecords([$ball])->assertCanNotSeeTableRecords([$art]);

        PrintRun::start($this->year, $this->mall, auth()->user(), Wish::findMany([$art->id, $ball->id]));
        $code = strtolower(Barcode::readable($ball->printRuns()->sole()->pivot->tag_code));
        Livewire::test(ListTags::class)->searchTable($code)->assertCanSeeTableRecords([$ball])->assertCanNotSeeTableRecords([$art, ...$others]);
    }

    public function test_the_paper_measurements_can_be_changed(): void
    {
        $this->get('/tags/test-sheet')->assertOk()->assertSee('size: legal portrait')->assertSee('width: 2.833in')->assertSee('left: 5.666in');

        Livewire::test(ListTags::class)
            ->callAction('paperMeasurements', ['top' => 1, 'left' => 0.5, 'width' => 2.7, 'height' => 13.5, 'gap' => 0])
            ->assertHasFormErrors(['width', 'height'])
            ->fillForm(['top' => 0.5, 'left' => 0.25, 'width' => 2.5, 'height' => 13, 'gap' => 0.125])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame(1, TagLayout::count());
        $this->get('/tags/test-sheet')->assertOk()->assertSee('height: 13in')->assertSee('left: 5.5in');
    }

    public function test_a_child_with_printed_tags_cannot_be_removed(): void
    {
        Repeater::fake();
        $household = $this->household(2);
        [$printed, $notPrinted] = $household->children->all();
        $this->printNew($this->mall, 1);

        $page = Livewire::test(EditHousehold::class, ['record' => $household->id]);
        $delete = fn (Child $child) => TestAction::make('delete')->schemaComponent('children')->arguments(['item' => "record-{$child->id}"]);

        $page->assertActionHidden($delete($printed))->assertActionVisible($delete($notPrinted));
    }

    public function test_a_location_that_was_sent_tags_cannot_be_deleted(): void
    {
        $this->household();
        $this->printNew($this->mall, 1);
        $this->year->locations()->detach();

        $this->assertFalse(auth()->user()->can('delete', $this->mall));
        $this->assertTrue(auth()->user()->can('delete', $this->bank));
    }

    public function test_earlier_years_can_only_be_looked_at(): void
    {
        $wish = $this->household()->children->sole()->wishes->first();
        $run = $this->printNew($this->mall, 1);
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();

        Livewire::test(ListTags::class)
            ->assertCanNotSeeTableRecords([$wish])
            ->filterTable('program_year_id', $this->year->id)
            ->assertCanSeeTableRecords([$wish])
            ->assertActionHidden(TestAction::make('print')->table($wish));
        $this->get("/print-log/{$run->id}/sheets")->assertForbidden();
    }

    public function test_a_code_that_looks_like_a_huge_number_can_be_searched(): void
    {
        $wish = $this->household()->children->sole()->wishes->first();
        $this->printNew($this->mall, 1);
        // 5E9 is also a way to write five billion, more than PostgreSQL allows for a child's number.
        DB::table('print_run_wish')->where('wish_id', $wish->id)->update(['tag_code' => 'K7QM5E9X']);

        $this->assertSame([$wish->id], Wish::query()->search('K7QM-5E9X')->pluck('id')->all());
        $this->assertSame(2, Wish::query()->search('27001-0001')->count());
        $this->assertSame(0, Wish::query()->search('27001-0002')->count());
    }

    public function test_seeing_and_printing_tags_are_separate_permissions(): void
    {
        $wish = $this->household()->children->sole()->wishes->first();
        $run = $this->printNew($this->mall, 1);
        $urls = ['/tags', '/print-log', '/tags/test-sheet', "/print-log/{$run->id}/sheets"];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $viewer = Role::findOrCreate('Viewer')->givePermissionTo('tags.view');
        $this->actingAs(User::factory()->create()->assignRole($viewer));
        $this->get('/tags')->assertOk();
        $this->get('/print-log')->assertOk();
        $this->get('/tags/test-sheet')->assertForbidden();
        $this->get("/print-log/{$run->id}/sheets")->assertForbidden();
        Livewire::test(ListTags::class)
            ->assertActionHidden('printPendingTags')
            ->assertActionHidden('paperMeasurements')
            ->assertActionHidden(TestAction::make('print')->table($wish));

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get('/tags/test-sheet')->assertRedirect('/login');
    }

    public function test_bag_tags_are_one_page_per_household_with_every_child(): void
    {
        $household = $this->household(2);

        Livewire::test(ListHouseholds::class)
            ->mountAction('printNewBagTags')
            ->assertMountedActionModalSee('One finished registration has no bag tag yet')
            ->callMountedAction()
            ->assertNotNotified()
            ->assertJs($this->openInNewTab(PrintRun::sole()));

        $run = PrintRun::sole();
        $code = $run->households->sole()->pivot->tag_code;
        $this->assertTrue($run->households->sole()->is($household));
        $this->assertMatchesRegularExpression('/^BAG[2-9A-HJKMNP-Z]{8}$/', $code);
        $this->get("/print-log/{$run->id}/sheets")
            ->assertOk()
            ->assertSee('size: letter portrait')
            ->assertSeeInOrder(['27001', 'Maria Example', 'Saturday, December 18, 9:00 AM', '<svg', Barcode::readable($code)], escape: false)
            ->assertSeeInOrder(['27001-0001', 'Girl, age 6', 'Youth S', '6X', '12', 'Art set', 'Soccer ball', '27001-0002', 'Art set', 'Soccer ball'])
            ->assertDontSee('Secretname');

        Livewire::test(ListPrintRuns::class)->assertTableColumnStateSet('printed', '1 bag tag', $run);
    }

    public function test_every_unprinted_bag_tag_is_printed_at_once(): void
    {
        $printed = $this->household();
        PrintRun::startBags($this->year, auth()->user(), Household::findMany([$printed->id]));
        $cancelled = $this->household();
        PrintRun::startBags($this->year, auth()->user(), Household::findMany([$cancelled->id]))->cancel();
        $new = $this->household();
        $this->household(finished: false);
        $this->household(year: ProgramYear::factory()->create(['year' => 2026]));

        Livewire::test(ListHouseholds::class)
            ->mountAction('printNewBagTags')
            ->assertMountedActionModalSee('2 finished registrations have no bag tag yet')
            ->callMountedAction()
            ->assertNotNotified()
            ->assertJs($this->openInNewTab(PrintRun::latest('id')->first()));

        $this->assertSame([$cancelled->id, $new->id], PrintRun::latest('id')->first()->households->modelKeys());
        $this->assertSame(3, PrintRun::count());

        // Now there are none left, so it says so without asking anything.
        Livewire::test(ListHouseholds::class)
            ->mountAction('printNewBagTags')
            ->assertActionNotMounted()
            ->assertNotified('Every finished registration already has a bag tag');
        $this->assertSame(3, PrintRun::count());
    }

    public function test_a_bag_tag_is_reprinted_from_its_row(): void
    {
        [$printed, $notPrinted] = [$this->household(), $this->household()];
        $first = PrintRun::startBags($this->year, auth()->user(), Household::findMany([$printed->id]));
        $reprint = fn (Household $household) => TestAction::make('reprintBagTag')->table($household);

        Livewire::test(ListHouseholds::class)
            ->assertActionHidden($reprint($notPrinted))
            ->callAction($reprint($printed))
            ->assertNotNotified()
            ->assertJs($this->openInNewTab(PrintRun::latest('id')->first()));

        $run = PrintRun::latest('id')->first();
        $this->assertFalse($run->is($first));
        $this->assertSame('Sam Staff', $run->user->name);
        $this->assertSame([$printed->id], $run->households->modelKeys());
        $this->assertNotSame($first->households->sole()->pivot->tag_code, $run->households->sole()->pivot->tag_code);

        // Seeing households is not enough, and earlier years can only be looked at.
        $staff = auth()->user();
        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Interviewer')->givePermissionTo('households.view')));
        Livewire::test(ListHouseholds::class)->assertActionHidden($reprint($printed));

        $this->actingAs($staff);
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();
        Livewire::test(ListHouseholds::class)
            ->filterTable('program_year_id', $this->year->id)
            ->assertCanSeeTableRecords([$printed])
            ->assertActionHidden($reprint($printed));
    }

    public function test_a_bag_tag_is_reprinted_from_the_household_page(): void
    {
        $household = $this->household();
        $page = fn () => Livewire::test(ViewHousehold::class, ['record' => $household->id]);
        $page()->assertActionHidden('reprintBagTag');

        PrintRun::startBags($this->year, auth()->user(), Household::findMany([$household->id]));
        $page()->callAction('reprintBagTag')
            ->assertNotNotified()
            ->assertJs($this->openInNewTab(PrintRun::latest('id')->first()));

        $this->assertSame(2, PrintRun::count());
        $this->assertCount(2, $household->printRuns->pluck('pivot.tag_code')->unique());

        // Seeing households is not enough, and earlier years can only be looked at.
        $staff = auth()->user();
        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Interviewer')->givePermissionTo('households.view')));
        $page()->assertActionHidden('reprintBagTag');

        $this->actingAs($staff);
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();
        $page()->assertActionHidden('reprintBagTag');
    }

    public function test_selected_bag_tags_are_reprinted_with_a_new_barcode(): void
    {
        $household = $this->household();
        $unfinished = $this->household(finished: false);
        PrintRun::startBags($this->year, auth()->user(), Household::findMany([$household->id]));

        Livewire::test(ListHouseholds::class)
            ->selectTableRecords([$household->id, $unfinished->id])
            ->callAction(TestAction::make('printBagTags')->table()->bulk());

        $this->assertSame([$household->id], PrintRun::latest('id')->first()->households->modelKeys());
        [$new, $old] = $household->printRuns->map(fn (PrintRun $run) => $run->pivot->tag_code)->all();
        $this->assertNotSame($old, $new);

        foreach ([$new, Barcode::readable($old)] as $code) {
            Livewire::test(ListHouseholds::class)->searchTable($code)
                ->assertCanSeeTableRecords([$household])
                ->assertCanNotSeeTableRecords([$unfinished]);
        }

        // Bag tags do not count as printing the gift tags.
        $this->assertCount(1, $this->printNew($this->mall, 100)->wishes);
    }

    public function test_bag_tags_need_access_to_households(): void
    {
        $household = $this->household();
        $run = PrintRun::startBags($this->year, auth()->user(), Household::findMany([$household->id]));

        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Printer')->givePermissionTo('tags.print')));
        $this->get('/print-log')->assertOk();
        $this->get("/print-log/{$run->id}/sheets")->assertForbidden();
        $this->assertFalse(auth()->user()->can('printBagTag', $household));

        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Interviewer')->givePermissionTo('households.view')));
        Livewire::test(ListHouseholds::class)->assertActionHidden('printNewBagTags');
        $this->assertFalse(auth()->user()->can('printBagTag', $household));
    }

    public function test_the_tag_pages_open_without_a_current_year(): void
    {
        $this->year->forceFill(['is_current' => false])->save();

        $this->get('/tags')->assertOk();
        $this->get('/print-log')->assertOk();
    }
}
