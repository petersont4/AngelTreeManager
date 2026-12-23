<?php

namespace Tests\Feature;

use App\Enums\TagStepType;
use App\Filament\Pages\TagsNeedingReprint;
use App\Models\Child;
use App\Models\Family;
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

class TagsNeedingReprintTest extends TestCase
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
        $family = Family::factory()->for($this->year)->create();
        $this->child = $family->children()->create([
            'first_name' => 'Ana', 'last_name' => 'Example', 'birthday' => '2020-12-01', 'gender' => 'girl',
            'shirt_size' => 'Youth S', 'pants_size' => '6X', 'shoe_size' => '12',
        ]);
        $this->art = $this->child->wishes()->create(['position' => 1, 'description' => 'Art set']);
        $this->ball = $this->child->wishes()->create(['position' => 2, 'description' => 'Soccer ball']);
        $family->forceFill(['completed_at' => now(), 'pickup_at' => '2027-12-18 09:00'])->save();

        $this->printTag($this->art, $this->mall);
        $this->printTag($this->ball, $this->bank);
        $this->travel(1)->hours();
    }

    private function printTag(Wish $wish, Location $location): PrintRun
    {
        return PrintRun::start($this->year, $location, auth()->user(), Wish::findMany([$wish->id]));
    }

    private function page(): Testable
    {
        return Livewire::test(TagsNeedingReprint::class);
    }

    /** @return array<string> */
    private function reasons(Wish $wish): array
    {
        return $wish->fresh()->reprintReasons();
    }

    public function test_tags_that_match_the_record_are_not_listed(): void
    {
        $this->page()->assertCountTableRecords(0)->assertSee('No tags need reprinting');
        $this->assertNull(TagsNeedingReprint::getNavigationBadge());

        // Details that are not on the tag don't matter.
        $this->child->update(['first_name' => 'Anna']);
        $this->page()->assertCountTableRecords(0);
    }

    public function test_changing_a_size_lists_both_tags_with_the_reason(): void
    {
        $this->child->update(['shirt_size' => 'Youth M', 'shoe_size' => '13']);

        $this->page()
            ->assertCanSeeTableRecords([$this->art, $this->ball], inOrder: true)
            ->assertSee('Shirt: Youth S, now Youth M')
            ->assertSee('Shoes: 12, now 13')
            ->assertDontSee('Pants:')
            ->filterTable('location', $this->bank->id)
            ->assertCanSeeTableRecords([$this->ball])
            ->assertCanNotSeeTableRecords([$this->art]);
        $this->assertSame('2', TagsNeedingReprint::getNavigationBadge());

        // Changing it back means the paper is right again.
        $this->child->update(['shirt_size' => 'Youth S', 'shoe_size' => '12']);
        $this->page()->assertCountTableRecords(0);
    }

    public function test_changing_a_wish_lists_only_its_own_tag(): void
    {
        $this->ball->update(['description' => 'Basketball']);

        $this->page()->assertCanSeeTableRecords([$this->ball])->assertCanNotSeeTableRecords([$this->art]);
        $this->assertSame(['Wish: Soccer ball, now Basketball'], $this->reasons($this->ball));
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
        $this->assertSame(['Gender: Girl, now Boy', 'Age: 6, now 8'], $this->reasons($this->art));
    }

    public function test_printing_from_the_list_takes_the_tag_off_it(): void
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
            ->assertNotified('Ready to print');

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
            ->callAction(TestAction::make('keep')->table($this->art))
            ->assertNotified('Taken off the list')
            ->assertCanSeeTableRecords([$this->ball])
            ->assertCanNotSeeTableRecords([$this->art]);
        $this->assertDatabaseHas('print_run_wish', ['wish_id' => $this->art->id, 'accepted_by' => auth()->id()]);
        $this->assertDatabaseHas('print_run_wish', ['wish_id' => $this->ball->id, 'accepted_by' => null]);

        $this->child->update(['pants_size' => '7']);
        $this->page()->assertCanSeeTableRecords([$this->art, $this->ball]);
        $this->assertSame(['Pants: 6X, now 7'], $this->reasons($this->art));
    }

    public function test_a_tag_marked_in_receive_donations_is_listed_until_it_is_printed(): void
    {
        auth()->user()->update(['name' => 'Sam Staff']);
        $this->art->addStep(TagStepType::NeedsReprint, $this->art->printRuns->first(), auth()->user());

        $this->page()
            ->assertCanSeeTableRecords([$this->art])
            ->assertCanNotSeeTableRecords([$this->ball])
            ->assertSee('Marked "needs reprinted" by Sam Staff on Nov 25')
            ->assertActionHidden(TestAction::make('keep')->table($this->art));

        // Both reasons are shown when the record was changed too.
        $this->art->update(['description' => 'Paint set']);
        $this->assertSame(
            ['Marked "needs reprinted" by Sam Staff on Nov 25', 'Wish: Art set, now Paint set'],
            $this->reasons($this->art),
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
            ->assertSee('Not back, marked for reprint by Sam Staff on Nov 25')
            ->assertActionHidden(TestAction::make('keep')->table($this->art));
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

    public function test_tags_printed_before_the_details_were_saved_are_not_listed(): void
    {
        DB::table('print_run_wish')->update(['printed_details' => null]);
        $this->child->update(['shirt_size' => 'Youth M']);

        $this->page()->assertCountTableRecords(0);
    }

    public function test_only_the_current_year_is_shown(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();
        $this->page()->assertCountTableRecords(0);

        ProgramYear::query()->update(['is_current' => false]);
        $this->get('/tags-needing-reprint')->assertOk();
    }

    public function test_seeing_the_list_and_printing_from_it_need_the_tag_permissions(): void
    {
        $this->child->update(['shirt_size' => 'Youth M']);

        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Viewer')->givePermissionTo('tags.view')));
        $this->get('/tags-needing-reprint')->assertOk();
        $this->page()
            ->assertCanSeeTableRecords([$this->art])
            ->assertActionHidden(TestAction::make('print')->table($this->art))
            ->assertActionHidden(TestAction::make('keep')->table($this->art));

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        $this->get('/tags-needing-reprint')->assertForbidden();
    }
}
