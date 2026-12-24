<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\TagStepType;
use App\Filament\Pages\LeftoverTags;
use App\Filament\Pages\ReceiveDonations;
use App\Filament\Pages\TagsNotReturned;
use App\Filament\Resources\PrintRuns\Pages\ListPrintRuns;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\ForgottenAngelTag;
use App\Models\Household;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\TagStep;
use App\Models\User;
use App\Models\Wish;
use App\Support\TagCounts;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class LeftoverTagsTest extends TestCase
{
    use RefreshDatabase;

    private ProgramYear $year;

    private Location $mall;

    private Location $bank;

    private Location $library;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->travelTo('2027-12-10 10:00');
        $this->actingAs(User::factory()->create(['name' => 'Sam Staff'])->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        [$this->mall, $this->bank, $this->library] = Location::factory()->count(3)
            ->sequence(['name' => 'Mall'], ['name' => 'Bank'], ['name' => 'Library'])->create()->all();
        $this->year->locations()->attach([$this->mall->id, $this->bank->id, $this->library->id]);
    }

    private function wish(string $description = 'Art set'): Wish
    {
        $household = Household::factory()->for($this->year)->create();
        $household->forceFill(['completed_at' => now()])->save();

        return $household->children()
            ->create(['first_name' => 'Secretname', 'last_name' => 'Secretname', 'birthday' => '2021-03-04'])
            ->wishes()->create(['position' => 1, 'description' => $description]);
    }

    /** Print the tag, and give the code on the paper. */
    private function print(Location $location, Wish $wish): string
    {
        return PrintRun::start($this->year, $location, auth()->user(), Wish::findMany([$wish->id]))
            ->wishes()->sole()->pivot->tag_code;
    }

    private function printAngel(Location $location, int $copies = 1): PrintRun
    {
        return PrintRun::startForgottenAngels($this->year, $location, auth()->user(), ['gender' => null, 'age' => '6', 'wish' => 'Puzzle'], $copies);
    }

    private function dispose(): Testable
    {
        return Livewire::test(LeftoverTags::class)->set('plan', 'dispose');
    }

    private function relocateTo(Location $to): Testable
    {
        return Livewire::test(LeftoverTags::class)->set('plan', 'relocate')->set('newLocationId', $to->id);
    }

    /** @param  array{int, int, int}|null  $expected  Sent, returned and not taken. */
    private function assertCounts(?array $expected, Location $location, bool $angels = false): void
    {
        $counts = ($angels ? TagCounts::forgottenAngelTags($this->year) : TagCounts::giftTags($this->year))->get($location->id);

        $this->assertSame($expected, $counts === null ? null : [$counts->sent, $counts->returned, $counts->notTaken]);
    }

    public function test_it_asks_what_happens_with_the_tags_and_where_they_go_before_scanning(): void
    {
        $code = $this->print($this->mall, $this->wish());

        Livewire::test(LeftoverTags::class)
            ->assertSee(['Dispose', 'Relocate'])
            ->assertDontSee(['Where are they going?', 'Scan leftover tags'])
            ->set('plan', 'relocate')
            ->assertSee('Where are they going?')
            ->assertDontSee('Scan leftover tags')
            ->set('newLocationId', $this->bank->id)->assertSee(['Scan leftover tags', 'Tags you scan now go to Bank.'])
            ->set('plan', 'dispose')->assertSee('Tags you scan now are disposed of.')->assertDontSee('Where are they going?');

        Livewire::test(LeftoverTags::class)->call('scan', $code)->assertForbidden();
        $this->assertDatabaseCount('tag_steps', 0);
    }

    public function test_tags_from_several_locations_are_scanned_together(): void
    {
        $codes = [$this->print($this->mall, $this->wish()), $this->print($this->bank, $this->wish('Ball'))];

        $this->relocateTo($this->library)
            ->call('scan', $codes[0])->assertReturned(true)
            ->call('scan', $codes[1])->assertReturned(true)
            ->assertSet('lastResult', '27002-0002, Ball, from Bank: put it with the tags for Library.');

        $this->assertCounts([1, 0, 1], $this->mall);
        $this->assertCounts([1, 0, 1], $this->bank);
        $this->assertCounts([2, 0, 0], $this->library);
    }

    public function test_a_disposed_tag_is_saved_at_once_and_leaves_tags_not_returned(): void
    {
        $wish = $this->wish();
        $code = $this->print($this->mall, $wish);

        $this->dispose()
            ->call('scan', strtolower($code))
            ->assertReturned(true)
            ->assertSet('lastResult', '27001-0001, Art set, from Mall: not taken. Dispose of it.')
            ->assertSee(['27001-0001', 'Disposed of', 'Dec 10, 10:00 AM', 'Sam Staff'])
            ->assertDontSee('Secretname')
            ->call('scan', $code)
            ->assertReturned(false)
            ->assertSee('This tag was already scanned');

        $this->assertCounts([1, 0, 1], $this->mall);
        $this->assertSame(0, Wish::query()->notReturned()->count());
        $this->assertSame(0, Wish::query()->pending()->count());
        $this->assertTrue($wish->fresh()->isNotTaken());
        // The gift is still missing.
        $this->assertCount(1, $wish->child->household->missingWishes());

        Livewire::test(ListTags::class)
            ->assertTableColumnStateSet('returned', 'Not taken', $wish)
            ->filterTable('returned', 'notTaken')->assertCanSeeTableRecords([$wish]);
    }

    public function test_a_relocated_tag_keeps_its_code_and_is_out_at_the_new_location(): void
    {
        [$art, $ball] = [$this->wish(), $this->wish('Ball')];
        [$artCode, $ballCode] = [$this->print($this->mall, $art), $this->print($this->mall, $ball)];
        $this->year->finishLocation($this->bank, auth()->user());

        $this->relocateTo($this->bank)
            ->call('scan', $artCode)->assertReturned(true)
            ->assertSet('lastResult', '27001-0001, Art set, from Mall: put it with the tags for Bank.')
            ->call('scan', $ballCode)->assertReturned(true)
            ->assertSee('Moved to Bank');

        $this->assertCounts([2, 0, 2], $this->mall);
        $this->assertCounts([2, 0, 0], $this->bank);
        $this->assertNull($this->year->finishOf($this->bank), 'New tags open a finished location again.');

        // Both in one line of the print log, that has no sheets and can't be cancelled.
        $move = PrintRun::query()->whereNotNull('moved_from_id')->sole();
        $this->assertTrue(auth()->user()->cannot('update', $move));
        Livewire::test(ListPrintRuns::class)->assertSee(['Moved from Mall', 'Moved'])->assertTableActionHidden('cancel', $move);

        Livewire::test(TagsNotReturned::class)->assertCanSeeTableRecords([$art, $ball])->assertSee('Bank')->assertDontSee('Mall');
        Livewire::test(ListTags::class)->assertTableColumnStateSet('prints', 'Once', $art)->assertTableColumnStateSet('location', 'Bank', $art);

        // The gift comes in with the same code, and counts for the new location.
        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $artCode)->assertDontSee(['This tag was replaced', 'left over'])
            ->call('complete');
        $this->assertCounts([2, 0, 2], $this->mall);
        $this->assertCounts([2, 1, 0], $this->bank);
    }

    public function test_a_tag_does_not_go_back_to_a_location_it_was_at(): void
    {
        $wish = $this->wish();
        $this->print($this->bank, $wish);
        $code = $this->print($this->mall, $wish);

        $this->relocateTo($this->bank)
            ->call('scan', $code)->assertReturned(false)
            ->assertSee(["This tag can't go to Bank", 'It was at Bank before'])
            ->call('goOn')->assertSet('code', $code)
            ->call('dispose')->assertSet('code', '')->assertDispatched('resume-scanner');

        $this->assertCounts([1, 0, 1], $this->mall);
        $this->assertCounts([1, 0, 0], $this->bank);
    }

    public function test_only_a_tag_that_is_still_good_can_be_relocated(): void
    {
        [$replaced, $lost, $changed, $substituted, $received] = [$this->wish(), $this->wish(), $this->wish(), $this->wish(), $this->wish()];
        $codes = array_map(fn (Wish $wish) => $this->print($this->mall, $wish), [$replaced, $lost, $changed, $substituted, $received]);
        $this->travel(1)->minutes();
        $this->print($this->library, $replaced);
        $lost->requestReprint(auth()->user());
        $changed->update(['description' => 'Doll']);
        $substituted->forceFill(['substituted_at' => now(), 'substituted_by' => auth()->id()])->save();
        $this->print($this->library, $received);
        $received->fresh()->addStep(TagStepType::Received, $received->fresh()->printRuns->first(), auth()->user());

        $page = $this->relocateTo($this->bank);
        $reasons = ['replaced by a newer tag', 'waiting to be printed again', 'details changed', 'already in the bag', 'replaced by a newer tag'];

        foreach ($codes as $index => $code) {
            $page->call('scan', $code)->assertReturned(false)->assertSee($reasons[$index])->call('dispose')->assertSet('code', '');
        }

        $this->assertCounts([5, 0, 5], $this->mall);
        $this->assertCounts(null, $this->bank);
        $this->assertSame([$replaced->id], Wish::query()->notReturned()->pluck('id')->all(), 'Its newer tag is still out.');
    }

    public function test_it_asks_before_putting_both_tags_of_a_child_at_one_location(): void
    {
        $first = $this->wish();
        $second = $first->child->wishes()->create(['position' => 2, 'description' => 'Ball']);
        $code = $this->print($this->mall, $first);
        $this->print($this->bank, $second);

        $this->relocateTo($this->bank)
            ->call('scan', $code)->assertReturned(false)
            ->assertSee('Both tags of 27001-0001 would be at Bank')
            ->call('goOn')->assertSet('code', '');

        $this->assertCounts([2, 0, 0], $this->bank);
    }

    public function test_a_tag_that_was_just_moved_is_not_moved_on_by_a_second_scan(): void
    {
        $code = $this->print($this->mall, $this->wish());
        $this->relocateTo($this->bank)->call('scan', $code)
            ->call('scan', $code)->assertReturned(false)
            ->assertSee(['This tag was already scanned', 'It was moved from Mall to Bank.'])
            ->call('dispose')->call('goOn')->assertSet('code', $code);

        $this->dispose()->call('scan', $code)->assertReturned(false)->assertSee(['It was moved from Mall to Bank.', 'Dispose of it']);
        $this->relocateTo($this->mall)->call('scan', $code)->assertReturned(false)->call('goOn')->assertSet('code', $code);
        $this->assertCounts([1, 0, 0], $this->bank);

        // Another day, it is left over there.
        $this->travel(1)->days();
        $this->dispose()->call('scan', $code)->assertReturned(true);
        $this->assertCounts([1, 0, 1], $this->bank);
    }

    public function test_a_tag_is_not_moved_to_where_it_already_is(): void
    {
        $code = $this->print($this->mall, $this->wish());

        $this->relocateTo($this->mall)
            ->call('scan', $code)->assertReturned(false)->assertSee('This tag was already at Mall')
            ->call('dispose')->call('goOn')->call('undo');

        $this->assertDatabaseCount('tag_steps', 0);
    }

    public function test_tags_that_can_not_be_left_over_are_refused(): void
    {
        [$received, $cancelled, $other] = [$this->wish(), $this->wish(), $this->wish()];
        $receivedCode = $this->print($this->mall, $received);
        $received->addStep(TagStepType::Received, $received->printRuns->first(), auth()->user());
        $cancelledCode = $this->print($this->mall, $cancelled);
        $cancelled->printRuns->first()->cancel();

        $page = $this->dispose();

        foreach ([$receivedCode => 'This tag came back with its gift', $cancelledCode => 'The printing of this tag was cancelled', 'NOPE' => 'This is not the code of a gift tag'] as $code => $heading) {
            $page->call('scan', $code)->assertReturned(false)->assertSee($heading)->call('goOn')->call('dispose')->call('undo');
        }

        $this->assertSame(0, TagStep::query()->where('step', TagStepType::NotTaken)->count());
        $this->assertCounts([1, 1, 0], $this->mall);
    }

    public function test_mistakes_can_be_taken_back(): void
    {
        [$art, $ball] = [$this->wish(), $this->wish('Ball')];
        [$artCode, $ballCode] = [$this->print($this->mall, $art), $this->print($this->mall, $ball)];

        // By scanning it again.
        $this->dispose()->call('scan', $artCode)->call('scan', $artCode)->call('undo')->assertSet('code', '');
        $this->assertCounts([2, 0, 0], $this->mall);

        $page = $this->relocateTo($this->bank)
            ->call('scan', $artCode)->call('scan', $ballCode)
            ->call('scan', $artCode)->assertReturned(false)->assertSee('It was moved from Mall to Bank.')->call('undo');
        $this->assertCounts([2, 0, 1], $this->mall);
        $this->assertCounts([1, 0, 0], $this->bank);

        // From the list.
        $page->callTableAction('undo', TagStep::query()->where('wish_id', $ball->id)->sole());
        $this->assertCounts([2, 0, 0], $this->mall);
        $this->assertCounts(null, $this->bank);
        $this->assertSame(0, PrintRun::query()->whereNotNull('moved_from_id')->count());
        $this->assertSame(2, Wish::query()->notReturned()->atLocation($this->mall)->count());

        // And it can be scanned again after that.
        $page->call('scan', $artCode)->assertReturned(true);
        $this->assertCounts([1, 0, 0], $this->bank);
    }

    public function test_a_move_can_not_be_taken_back_once_the_gift_is_in(): void
    {
        $wish = $this->wish();
        $code = $this->print($this->mall, $wish);
        $page = $this->relocateTo($this->bank)->call('scan', $code);
        $wish->refresh()->addStep(TagStepType::Received, $wish->printRuns->first(), auth()->user());

        $page->callTableAction('undo', TagStep::query()->where('step', TagStepType::NotTaken)->sole())
            ->assertNotified('This can\'t be undone anymore');

        $this->assertCounts([1, 0, 1], $this->mall);
        $this->assertCounts([1, 1, 0], $this->bank);
    }

    public function test_a_gift_that_comes_in_later_means_the_tag_was_taken_after_all(): void
    {
        $wish = $this->wish();
        $code = $this->print($this->mall, $wish);
        $this->dispose()->call('scan', $code);

        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $code)->assertSee('This tag was scanned as left over')
            ->call('complete')->assertSet('code', '');

        $this->assertCounts([1, 1, 0], $this->mall);
        $this->assertFalse($wish->fresh()->isNotTaken());
        $this->dispose()->assertSee('No leftover tags yet');

        $wish->fresh()->cancelReceived();
        $this->assertCounts([1, 0, 1], $this->mall);
    }

    public function test_a_tag_can_move_twice(): void
    {
        $wish = $this->wish();
        $code = $this->print($this->mall, $wish);
        $this->relocateTo($this->bank)->call('scan', $code);
        $this->relocateTo($this->library)->call('scan', $code)->assertReturned(false)->call('goOn')->assertSet('code', '')->assertSee(['Moved to Library', 'Moved to Bank']);
        $this->travel(1)->days();
        $this->dispose()->call('scan', $code)->assertReturned(true);

        foreach ([$this->mall, $this->bank, $this->library] as $location) {
            $this->assertCounts([1, 0, 1], $location);
        }
    }

    public function test_forgotten_angel_tags_are_counted_apart(): void
    {
        $codes = $this->printAngel($this->mall, 3)->forgottenAngel->tags->pluck('tag_code');

        $this->dispose()
            ->call('scan', $codes[0])->assertReturned(true)
            ->assertSet('lastResult', 'Forgotten Angel, Puzzle, from Mall: not taken. Dispose of it.');
        $this->assertCounts([3, 0, 1], $this->mall, angels: true);

        $page = $this->relocateTo($this->bank)
            ->call('scan', $codes[1])->assertReturned(true)
            ->call('scan', $codes[2])->assertReturned(true);
        $this->assertCounts([3, 0, 3], $this->mall, angels: true);
        $this->assertCounts([2, 0, 0], $this->bank, angels: true);
        $this->assertCounts(null, $this->mall);
        $this->travel(1)->days();
        $this->relocateTo($this->mall)->call('scan', $codes[1])->assertReturned(false)->assertSee('It was at Mall before');

        // Received at its new location.
        Livewire::test(ReceiveDonations::class)->call('lookUp', $codes[1])->call('complete')->assertSet('code', '');
        $this->assertCounts([2, 1, 0], $this->bank, angels: true);

        $page->call('scan', $codes[2])->assertReturned(false)->call('undo');
        $this->assertCounts([3, 0, 2], $this->mall, angels: true);
        $this->assertCounts([1, 1, 0], $this->bank, angels: true);

        $this->dispose()->call('scan', $codes[0])->call('undo');
        $this->assertCounts([3, 0, 1], $this->mall, angels: true);

        // Taking back the last one leaves no empty line in the print log.
        $tag = $this->printAngel($this->mall)->forgottenAngel->tags->sole();
        $this->assertTrue($tag->move($this->library, auth()->user()));
        $this->assertTrue($tag->cancelNotTaken());
        $this->assertSame(1, ForgottenAngelTag::query()->where('tag_code', $tag->tag_code)->count());
        $this->assertSame(0, PrintRun::query()->where('location_id', $this->library->id)->count());
    }

    public function test_a_location_is_marked_finished_by_hand_and_more_tags_open_it_again(): void
    {
        $this->print($this->mall, $this->wish());

        $mall = ['location' => $this->mall->id];
        $page = Livewire::test(LeftoverTags::class)
            ->assertSee('1 sent, 0 came back')
            ->assertDontSee('1 taken')
            ->callAction('finish', arguments: $mall)
            ->assertSee(['1 taken', 'Finished Dec 10, 10:00 AM, by Sam Staff']);
        $this->assertNotNull($this->year->finishOf($this->mall));

        $page->callAction('reopen', arguments: $mall);
        $this->assertNull($this->year->finishOf($this->mall));

        foreach ([fn () => $this->print($this->mall, $this->wish()), fn () => $this->printAngel($this->mall)] as $print) {
            $this->year->finishLocation($this->mall, auth()->user());
            $print();
            $this->assertNull($this->year->finishOf($this->mall));
        }

        // Also when it was taken off the year's list after the tags went out.
        $this->year->locations()->detach($this->mall);
        $page->callAction('finish', arguments: $mall);
        $this->assertNotNull($this->year->finishOf($this->mall));
    }

    public function test_only_people_who_receive_donations_can_open_it(): void
    {
        $this->actingAs(User::factory()->create()->givePermissionTo(Permission::PrintTags));
        $this->get('/leftover-tags')->assertForbidden();

        $this->actingAs(User::factory()->create()->givePermissionTo(Permission::ReceiveDonations));
        $this->get('/leftover-tags')->assertOk();

        $this->year->forceFill(['is_current' => false])->save();
        $this->get('/leftover-tags')->assertOk()->assertSee('There is no current program year');
    }
}
