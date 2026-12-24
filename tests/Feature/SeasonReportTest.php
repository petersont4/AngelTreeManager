<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TagStepType;
use App\Filament\Pages\SeasonReport as SeasonReportPage;
use App\Models\ForgottenAngelTag;
use App\Models\Household;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use App\Models\Wish;
use App\Support\SeasonReport;
use App\Support\TagResults;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SeasonReportTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private Location $mall;

    private Location $bank;

    private SeasonReport $report;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-22 10:00');
        $this->actingAs(User::factory()->create()->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);
        $this->bank = Location::factory()->create(['name' => 'Bank']);
        $this->year->locations()->attach([$this->mall->id, $this->bank->id]);
        $this->report = new SeasonReport($this->year);
    }

    private function household(int $children, ?ProgramYear $year = null): Household
    {
        $household = Household::factory()->for($year ?? $this->year)->create();
        $household->forceFill(['completed_at' => now()])->save();

        for ($child = 0; $child < $children; $child++) {
            $household->children()->create(['first_name' => 'Secretname', 'last_name' => 'Secretname', 'birthday' => '2021-03-04']);
        }

        return $household;
    }

    /** @return list<Wish> */
    private function wishes(int $count, ?ProgramYear $year = null): array
    {
        return $this->household($count, $year)->children
            ->map(fn ($child) => $child->wishes()->create(['position' => 1, 'description' => 'Art set']))
            ->all();
    }

    private function print(Location $location, Wish ...$wishes): PrintRun
    {
        return PrintRun::start($this->year, $location, auth()->user(), Wish::findMany(array_column($wishes, 'id')));
    }

    /** Saved directly: these tests are about counting, and scanning has tests of its own. */
    private function step(TagStepType $type, PrintRun $copy, Wish ...$wishes): void
    {
        foreach ($wishes as $wish) {
            $wish->steps()->create(['print_run_id' => $copy->id, 'step' => $type, 'user_id' => auth()->id()]);
        }
    }

    private function finish(Location $location): void
    {
        $this->year->finishLocation($location, auth()->user());
        $this->report = new SeasonReport($this->year);
    }

    public function test_households_are_served_once_their_bag_is_picked_up(): void
    {
        $this->household(3)->forceFill(['picked_up_at' => now()])->save();
        $this->household(2);
        $this->household(4)->forceFill(['completed_at' => null])->save();
        $this->household(5, ProgramYear::factory()->create(['year' => 2026]))->forceFill(['picked_up_at' => now()])->save();

        $this->assertSame(['registered' => 2, 'served' => 1], $this->report->households());
        $this->assertSame(['registered' => 5, 'served' => 3], $this->report->children());
    }

    public function test_taken_is_not_known_until_the_location_is_finished(): void
    {
        [$back, $left, $gone, $never] = $wishes = $this->wishes(4);
        $run = $this->print($this->mall, ...$wishes);
        $this->step(TagStepType::Received, $run, $back);
        $this->step(TagStepType::NotTaken, $run, $left);

        $before = new TagResults(returned: 1, notTaken: 1, unknown: 2);
        $this->assertEquals($before, $this->report->tags());
        $this->assertEquals(['Mall' => $before], $this->report->locations()->all());
        $this->assertNull($before->taken());

        $this->finish($this->mall);

        $after = new TagResults(returned: 1, neverReturned: 2, notTaken: 1);
        $this->assertEquals($after, $this->report->tags());
        $this->assertEquals(['Mall' => $after], $this->report->locations()->all());
        $this->assertSame([4, 3, 3], [$after->sent(), $after->taken(), $after->unreturned()]);
    }

    public function test_a_reprinted_tag_counts_once_in_total_and_at_each_location(): void
    {
        [$wish] = $this->wishes(1);
        $this->step(TagStepType::NotTaken, $this->print($this->mall, $wish), $wish);
        $this->step(TagStepType::Received, $this->print($this->bank, $wish), $wish);
        $this->finish($this->mall);

        $this->assertEquals(new TagResults(returned: 1), $this->report->tags());
        $this->assertEquals([
            'Bank' => new TagResults(returned: 1),
            'Mall' => new TagResults(notTaken: 1),
        ], $this->report->locations()->all());
    }

    public function test_a_leftover_tag_that_moved_counts_once_in_total_and_at_both_locations(): void
    {
        [$wish] = $this->wishes(1);
        $run = $this->print($this->mall, $wish);
        $this->assertTrue($wish->moveCopy($wish->printRuns()->findOrFail($run->id), $this->bank, auth()->user()));
        $this->finish($this->mall);

        $this->assertEquals(new TagResults(unknown: 1), $this->report->tags());
        $this->assertEquals([
            'Bank' => new TagResults(unknown: 1),
            'Mall' => new TagResults(notTaken: 1),
        ], $this->report->locations()->all());
    }

    public function test_the_newest_copy_says_if_an_unreturned_tag_was_taken(): void
    {
        [$wish] = $this->wishes(1);
        $this->step(TagStepType::NotTaken, $this->print($this->mall, $wish), $wish);
        $this->print($this->bank, $wish);
        $this->finish($this->mall);

        $this->assertEquals(new TagResults(unknown: 1), $this->report->tags());

        $this->finish($this->bank);

        $this->assertEquals(new TagResults(neverReturned: 1), $this->report->tags());
    }

    public function test_a_gift_that_comes_in_with_a_tag_marked_not_taken_counts_as_returned(): void
    {
        [$wish] = $this->wishes(1);
        $run = $this->print($this->mall, $wish);
        $this->step(TagStepType::NotTaken, $run, $wish);
        $this->step(TagStepType::Received, $run, $wish);

        $this->assertEquals(new TagResults(returned: 1), $this->report->tags());
        $this->assertEquals(['Mall' => new TagResults(returned: 1)], $this->report->locations()->all());
    }

    public function test_a_step_that_was_taken_back_does_not_count(): void
    {
        [$wish, $other] = $this->wishes(2);
        $run = $this->print($this->mall, $wish, $other);
        $this->step(TagStepType::Received, $run, $wish);
        $this->step(TagStepType::NotTaken, $run, $other);
        $wish->steps()->update(['cancelled_at' => now()]);
        $other->steps()->update(['cancelled_at' => now()]);

        $this->assertEquals(new TagResults(unknown: 2), $this->report->tags());
        $this->assertEquals(['Mall' => new TagResults(unknown: 2)], $this->report->locations()->all());
    }

    public function test_a_cancelled_printing_counts_only_for_gifts_that_came_back_with_it(): void
    {
        [$back, $other] = $this->wishes(2);
        $run = $this->print($this->mall, $back, $other);
        $this->step(TagStepType::Received, $run, $back);
        $run->cancel();

        $this->assertEquals(new TagResults(returned: 1), $this->report->tags());
        $this->assertEquals(['Mall' => new TagResults(returned: 1)], $this->report->locations()->all());
    }

    public function test_a_substituted_tag_is_unreturned_until_its_gift_comes_in(): void
    {
        [$wish] = $this->wishes(2);
        $wish->forceFill(['substituted_at' => now(), 'substituted_by' => auth()->id()])->save();
        $run = $this->print($this->mall, $wish);

        $this->assertSame(1, $this->report->substituted());
        $this->assertSame(1, $this->report->tags()->unreturned());

        $this->step(TagStepType::Received, $run, $wish);

        $this->assertSame(0, $this->report->substituted());
        $this->assertEquals(new TagResults(returned: 1), $this->report->tags());
    }

    public function test_forgotten_angel_tags_are_counted_apart(): void
    {
        $details = ['gender' => null, 'age' => '6 to 8', 'wish' => 'Art set'];
        $run = PrintRun::startForgottenAngels($this->year, $this->mall, auth()->user(), $details, copies: 5);
        PrintRun::startForgottenAngels($this->year, $this->bank, auth()->user(), $details, copies: 2)->cancel();
        [$back, $left] = $run->forgottenAngel->tags;
        $back->receive(auth()->user());
        ForgottenAngelTag::query()->whereKey($left->id)->update(['not_taken_at' => now()]);

        $this->assertEquals(['Mall' => new TagResults(returned: 1, notTaken: 1, unknown: 3)], $this->report->forgottenAngels()->all());
        $this->assertEquals(new TagResults, $this->report->tags());
        $this->assertEmpty($this->report->locations());

        $this->finish($this->mall);

        $this->assertEquals(['Mall' => new TagResults(returned: 1, neverReturned: 3, notTaken: 1)], $this->report->forgottenAngels()->all());
    }

    public function test_the_page_shows_the_numbers_without_names(): void
    {
        [$back, $left, $gone] = $wishes = $this->wishes(3);
        $run = $this->print($this->mall, ...$wishes);
        $this->step(TagStepType::Received, $run, $back);
        $this->step(TagStepType::NotTaken, $run, $left);
        $this->print($this->bank, ...$this->wishes(1));
        $this->finish($this->mall);

        Livewire::test(SeasonReportPage::class)
            ->assertSee('2027 season report')
            ->assertSeeText(['Households served', 'of 2 registered', '25% of 4 printed'])
            ->assertSeeInOrder(['Tags at each location', '<th scope="row">Bank</th>', 'Not known yet', '<th scope="row">Mall</th>', '<td>3</td>', '<td>1</td>', '<td>2</td>', '<td>1</td>', '<td>1</td>'], false)
            ->assertDontSee('Tags for spare gifts')
            ->assertDontSee('Secretname');
    }

    public function test_every_returned_gift_counts_as_a_donor(): void
    {
        [$back, $out] = $this->wishes(2);
        $this->step(TagStepType::Received, $this->print($this->mall, $back, $out), $back);
        $details = ['gender' => null, 'age' => '6 to 8', 'wish' => 'Art set'];
        PrintRun::startForgottenAngels($this->year, $this->mall, auth()->user(), $details, copies: 3)
            ->forgottenAngel->tags->take(2)->each->receive(auth()->user());

        Livewire::test(SeasonReportPage::class)
            ->assertViewHas('donors', 3)
            ->assertViewHas('households', ['registered' => 1, 'served' => 0])
            ->assertSeeText('Number of donors');
    }

    public function test_an_earlier_year_can_be_chosen(): void
    {
        $earlier = ProgramYear::factory()->create(['year' => 2026]);
        $this->household(2, $earlier)->forceFill(['picked_up_at' => now()])->save();

        Livewire::test(SeasonReportPage::class)
            ->assertSet('year', '2027')
            ->assertSeeText('of 0 registered')
            ->set('year', '2026')
            ->assertSee('2026 season report')
            ->assertSeeText('of 2 registered');

        // Such as from an old link.
        Livewire::withQueryParams(['year' => 'nonsense'])->test(SeasonReportPage::class)->assertSet('year', '2027');
    }

    public function test_it_opens_with_nothing_to_report(): void
    {
        Livewire::test(SeasonReportPage::class)->assertSee('No tags were sent to a location yet.');

        $this->year->delete();

        $this->get(SeasonReportPage::getUrl())->assertOk()->assertSee('No program year is set up yet');
    }

    public function test_it_has_its_own_permission(): void
    {
        $this->get(SeasonReportPage::getUrl())->assertOk();

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        $this->get(SeasonReportPage::getUrl())->assertForbidden();

        $this->actingAs(User::factory()->create()->givePermissionTo(Permission::ViewSeasonReport));
        $this->get(SeasonReportPage::getUrl())->assertOk();
    }
}
