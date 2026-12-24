<?php

namespace Tests\Feature;

use App\Enums\TagStepType;
use App\Filament\Pages\CheckIn;
use App\Filament\Pages\GiftCards;
use App\Filament\Pages\LeftoverTags;
use App\Filament\Pages\TagsNotReturned;
use App\Filament\Resources\ForgottenAngels\Pages\ListForgottenAngels;
use App\Filament\Resources\Households\Pages\ListHouseholds;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\PrintRuns\Pages\ListPrintRuns;
use App\Filament\Resources\ProgramYears\Pages\ListProgramYears;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\WaitingRoomVideos\Pages\ManageWaitingRoomVideos;
use App\Filament\Widgets\ForgottenAngelsStillOut;
use App\Models\Child;
use App\Models\Household;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use App\Models\WaitingRoomVideo;
use App\Models\Wish;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SortListsTest extends TestCase
{
    use RefreshDatabase;

    private ProgramYear $year;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->travelTo('2027-12-18 09:00');
        $this->admin = User::factory()->create(['name' => 'Alex Admin'])->assignRole('Administrator');
        $this->actingAs($this->admin);

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
    }

    private function household(array $answers = [], array $dates = [], ?ProgramYear $year = null): Household
    {
        $household = Household::factory()->for($year ?? $this->year)->create($answers);
        $household->forceFill(['completed_at' => now(), ...$dates])->save();

        return $household;
    }

    private function wish(string $description = 'Doll', array $child = [], ?Household $household = null): Wish
    {
        return Child::factory()->for($household ?? $this->household())->create($child)
            ->wishes()->create(['position' => 1, 'description' => $description]);
    }

    private function print(Location $location, Wish ...$wishes): PrintRun
    {
        return PrintRun::start($this->year, $location, $this->admin, Wish::findMany(array_column($wishes, 'id')));
    }

    /**
     * Click the heading once for this order, and once more for the opposite.
     *
     * @param  list<Model>  $records
     */
    private function assertSorts(Testable $list, string $column, array $records): void
    {
        $list->sortTable($column)->assertCanSeeTableRecords($records, inOrder: true)
            ->sortTable($column, 'desc')->assertCanSeeTableRecords(array_reverse($records), inOrder: true);
    }

    /** @return array<string, array{class-string}> */
    public static function lists(): array
    {
        return [
            'households' => [ListHouseholds::class],
            'tags' => [ListTags::class],
            'tags not returned' => [TagsNotReturned::class],
            'Forgotten Angel tags' => [ListForgottenAngels::class],
            'Forgotten Angel tags not returned' => [ForgottenAngelsStillOut::class],
            'leftover tags' => [LeftoverTags::class],
            'print log' => [ListPrintRuns::class],
            'locations' => [ListLocations::class],
            'program years' => [ListProgramYears::class],
            'permission levels' => [ListRoles::class],
            'users' => [ListUsers::class],
            'gift cards' => [GiftCards::class],
        ];
    }

    #[DataProvider('lists')]
    public function test_every_column_has_a_heading_that_sorts(string $page): void
    {
        // That list is left out while there is nothing on it.
        PrintRun::startForgottenAngels($this->year, Location::factory()->create(), $this->admin, ['gender' => null, 'age' => '6', 'wish' => 'Puzzle'], 1);

        $list = Livewire::test($page);

        foreach ($list->instance()->getTable()->getColumns() as $name => $column) {
            $this->assertTrue($column->isSortable(), "{$name} can't be sorted.");
            $this->assertNotSame('', (string) $column->getLabel(), "{$name} has no heading to click.");

            $list->sortTable($name)->assertSuccessful()->sortTable($name, 'desc')->assertSuccessful();
        }
    }

    public function test_households_sort_by_what_each_column_shows(): void
    {
        $zimmer = $this->household(['guardian_first_name' => 'Ann', 'guardian_last_name' => 'Zimmer'], ['completed_at' => null]);
        $lower = $this->household(['guardian_first_name' => 'Bea', 'guardian_last_name' => 'de Vries'], ['picked_up_at' => now()]);
        $adams = $this->household(['guardian_first_name' => 'Zoe', 'guardian_last_name' => 'Adams']);

        // The first child decides, whatever the others are called.
        Child::factory()->for($zimmer)->create(['first_name' => 'Cal', 'last_name' => 'Baker']);
        Child::factory()->for($zimmer)->create(['first_name' => 'Abe', 'last_name' => 'Aaron']);
        Child::factory()->for($lower)->create(['first_name' => 'Ada', 'last_name' => 'baker']);
        Child::factory()->for($adams)->create(['first_name' => 'Ada', 'last_name' => 'Young']);

        PrintRun::startBags($this->year, $this->admin, Household::findMany([$adams->id, $lower->id]));
        PrintRun::startBags($this->year, $this->admin, Household::findMany([$lower->id]));

        $list = Livewire::test(ListHouseholds::class)->assertCanSeeTableRecords([$adams, $lower, $zimmer], inOrder: true);

        $this->assertSorts($list, 'full_number', [$zimmer, $lower, $adams]);
        $this->assertSorts($list, 'guardian_name', [$adams, $lower, $zimmer]);
        $this->assertSorts($list, 'status', [$zimmer, $adams, $lower]);
        $this->assertSorts($list, 'children.name', [$lower, $zimmer, $adams]);
        $this->assertSorts($list, 'bag_tag', [$zimmer, $adams, $lower]);
    }

    public function test_a_third_click_brings_the_first_order_back(): void
    {
        [$first, $second] = [$this->household(['guardian_last_name' => 'Adams']), $this->household(['guardian_last_name' => 'Zimmer'])];

        Livewire::test(ListHouseholds::class)
            ->call('sortTable', 'full_number')
            ->assertCanSeeTableRecords([$first, $second], inOrder: true)
            ->call('sortTable', 'full_number')
            ->call('sortTable', 'full_number')
            ->assertSet('tableSort', null)
            ->assertCanSeeTableRecords([$second, $first], inOrder: true);
    }

    public function test_numbers_and_ages_sort_across_years(): void
    {
        $lastYear = ProgramYear::factory()->create(['year' => 2026]);

        // Added to the first household after the second one had a child.
        $household = $this->household();
        $first = $this->wish(child: ['birthday' => '2020-12-19'], household: $household);
        $second = $this->wish(child: ['birthday' => '2020-12-18']);
        $added = $this->wish(child: ['birthday' => '2027-03-01'], household: $household);

        // Was 5 at Christmas 2026, although older than the others.
        $old = $this->wish(child: ['birthday' => '2020-12-26'], household: $this->household(year: $lastYear));
        $this->assertSame([6, 7, 0, 5], [$first->child->age, $second->child->age, $added->child->age, $old->child->age]);

        $list = Livewire::test(ListTags::class)->removeTableFilter('program_year_id');

        $this->assertSorts($list, 'child.full_number', [$old, $first, $added, $second]);
        $this->assertSorts($list, 'child.age', [$added, $old, $first, $second]);
    }

    public function test_tags_sort_by_printing_location_and_status(): void
    {
        [$bank, $mall] = [Location::factory()->create(['name' => 'bank']), Location::factory()->create(['name' => 'Mall'])];
        [$plain, $changed, $damaged, $lost, $leftOver, $received] = [$this->wish('art set'), $this->wish('Ball'), $this->wish('Car'), $this->wish('doll'), $this->wish('Kite'), $this->wish('Puzzle')];

        $this->print($mall, $lost);
        $run = $this->print($mall, $changed, $damaged, $leftOver, $received);
        $this->print($bank, $lost);

        $this->travel(1)->minutes();
        $changed->update(['description' => 'Basketball']);
        $damaged->addStep(TagStepType::NeedsReprint, $run, $this->admin);
        $lost->refresh()->requestReprint($this->admin);
        $leftOver->addStep(TagStepType::NotTaken, $run, $this->admin);
        $received->addStep(TagStepType::Received, $run, $this->admin);

        $list = Livewire::test(ListTags::class);

        $this->assertSorts($list, 'description', [$plain, $changed, $damaged, $lost, $leftOver, $received]);
        $this->assertSorts($list, 'returned', [$changed, $damaged, $lost, $leftOver, $received, $plain]);
        $list->sortTable('prints')->assertCanSeeTableRecords([$plain, $changed, $damaged, $leftOver, $received, $lost], inOrder: true);
        $list->sortTable('location')->assertCanSeeTableRecords([$lost, $changed, $damaged, $leftOver, $received], inOrder: true);
    }

    public function test_tags_not_returned_sort_within_each_location_or_across_all(): void
    {
        [$bank, $mall] = [Location::factory()->create(['name' => 'Bank']), Location::factory()->create(['name' => 'Mall'])];
        [$puzzle, $art, $doll, $ball] = [$this->wish('Puzzle'), $this->wish('Art set'), $this->wish('Doll'), $this->wish('Ball')];
        $this->print($bank, $puzzle, $doll);
        $this->print($mall, $art, $ball);

        Livewire::test(TagsNotReturned::class)
            ->assertCanSeeTableRecords([$puzzle, $doll, $art, $ball], inOrder: true)
            ->sortTable('description')
            ->assertCanSeeTableRecords([$doll, $puzzle, $art, $ball], inOrder: true)
            ->sortTable('description', 'desc')
            ->assertCanSeeTableRecords([$puzzle, $doll, $ball, $art], inOrder: true)
            ->assertSee('2 tags not returned')
            ->assertTableColumnHidden('sent_to')
            // Without the groups, the whole list sorts and every row says where its tag is.
            ->set('isGrouped', false)
            ->assertCanSeeTableRecords([$puzzle, $doll, $ball, $art], inOrder: true)
            ->assertDontSee('2 tags not returned')
            ->assertTableColumnStateSet('sent_to', 'Mall', $art)
            ->sortTable('description', 'asc')
            ->assertCanSeeTableRecords([$art, $ball, $doll, $puzzle], inOrder: true)
            ->sortTable('sent_to', 'desc')
            ->assertCanSeeTableRecords([$art, $ball, $puzzle, $doll], inOrder: true)
            ->set('isGrouped', true)
            ->assertCanSeeTableRecords([$puzzle, $doll, $art, $ball], inOrder: true);
    }

    public function test_leftover_tags_sort_by_what_happened_to_them(): void
    {
        [$mall, $bank, $zoo] = array_map(fn (string $name) => Location::factory()->create(['name' => $name]), ['Mall', 'bank', 'Zoo']);
        $this->year->locations()->attach([$mall->id, $bank->id, $zoo->id]);
        [$ball, $art, $doll] = [$this->wish('Ball'), $this->wish('art set'), $this->wish('Doll')];
        $this->print($mall, $ball, $art, $doll);
        $ball->moveCopy($ball->printRuns->first(), $zoo, $this->admin);
        $art->addStep(TagStepType::NotTaken, $art->printRuns->first(), $this->admin);
        $doll->moveCopy($doll->printRuns->first(), $bank, $this->admin);
        [$ball, $art, $doll] = array_map(fn (Wish $wish) => $wish->steps()->sole(), [$ball, $art, $doll]);

        $list = Livewire::test(LeftoverTags::class)->set('locationId', $mall->id)->assertCanSeeTableRecords([$doll, $art, $ball], inOrder: true);
        $this->assertSorts($list, 'wish.child.full_number', [$ball, $art, $doll]);
        $this->assertSorts($list, 'wish.description', [$art, $ball, $doll]);
        $this->assertSorts($list, 'outcome', [$art, $doll, $ball]);
    }

    public function test_the_print_log_sorts_bag_tags_and_gift_tags_by_their_count(): void
    {
        $location = Location::factory()->create();
        $wishes = [$this->wish(), $this->wish(), $this->wish()];

        $three = $this->print($location, ...$wishes);
        $two = PrintRun::startBags($this->year, $this->admin, Household::query()->limit(2)->get());
        $four = PrintRun::startForgottenAngels($this->year, $location, $this->admin, ['gender' => null, 'age' => '6', 'wish' => 'Puzzle'], 4);
        $one = $this->print($location, $wishes[0]);

        $this->assertSorts(Livewire::test(ListPrintRuns::class), 'printed', [$one, $two, $three, $four]);
    }

    public function test_forgotten_angel_tags_sort_by_what_each_column_shows(): void
    {
        [$bank, $mall] = [Location::factory()->create(['name' => 'bank']), Location::factory()->create(['name' => 'Mall'])];
        $print = fn (Location $location, ?string $gender, string $age, string $wish, int $received) => tap(
            PrintRun::startForgottenAngels($this->year, $location, $this->admin, ['gender' => $gender, 'age' => $age, 'wish' => $wish], 3)->forgottenAngel,
            fn ($angel) => $angel->tags->take($received)->each->receive($this->admin),
        );

        $girl = $print($mall, 'girl', '6 to 8', 'art set', 1);
        $boy = $print($mall, 'boy', '10', 'Ball', 0);
        $any = $print($bank, null, '9 to 12', 'Car', 2);

        $list = Livewire::test(ListForgottenAngels::class)->assertCanSeeTableRecords([$any, $boy, $girl], inOrder: true);
        $this->assertSorts($list, 'wish', [$girl, $boy, $any]);
        $this->assertSorts($list, 'person', [$any, $boy, $girl]);
        $this->assertSorts($list, 'received', [$boy, $girl, $any]);
        $list->sortTable('printRun.location.name', 'desc')->assertCanSeeTableRecords([$boy, $girl, $any]);

        // Within each location.
        Livewire::test(ForgottenAngelsStillOut::class)
            ->sortTable('out')->assertCanSeeTableRecords([$any, $girl, $boy], inOrder: true)
            ->sortTable('out', 'desc')->assertCanSeeTableRecords([$any, $boy, $girl], inOrder: true)
            ->assertTableColumnHidden('printRun.location.name');

        // Without the groups, across all of them.
        $list = Livewire::test(ForgottenAngelsStillOut::class, ['isGrouped' => false])->assertTableColumnVisible('printRun.location.name');
        $this->assertSorts($list, 'out', [$any, $girl, $boy]);
    }

    public function test_program_years_sort_by_their_first_pickup_day(): void
    {
        $nextYear = ProgramYear::factory()->create(['year' => 2028]);
        $this->year->pickupDays()->createMany([
            ['date' => '2027-12-20', 'opens_at' => '09:00', 'closes_at' => '12:00'],
            ['date' => '2027-12-18', 'opens_at' => '09:00', 'closes_at' => '12:00'],
        ]);
        $nextYear->pickupDays()->create(['date' => '2027-12-19', 'opens_at' => '09:00', 'closes_at' => '12:00']);

        $this->assertSorts(Livewire::test(ListProgramYears::class), 'pickupDays.date', [$this->year, $nextYear]);
    }

    /** @param  list<Model>  $records */
    private function assertNeverSorts(Testable $list, string $column, array $records): void
    {
        foreach ($list->instance()->getTable()->getColumns() as $name => $each) {
            $this->assertFalse($each->isSortable(), "{$name} can be sorted.");
        }

        // Also when a browser asks for it anyway.
        $list->call('sortTable', $column)->assertCanSeeTableRecords($records, inOrder: true);
    }

    public function test_the_waiting_list_always_stays_in_the_order_to_call_households(): void
    {
        $zimmer = $this->household(['guardian_last_name' => 'Zimmer'], ['pickup_at' => '2027-12-18 08:55', 'checked_in_at' => now()]);
        $adams = $this->household(['guardian_last_name' => 'Adams'], ['pickup_at' => '2027-12-18 09:00', 'checked_in_at' => now()]);

        $this->assertNeverSorts(Livewire::test(CheckIn::class), 'guardian_name', [$zimmer, $adams]);
    }

    public function test_gift_cards_sort_by_their_amount(): void
    {
        $this->year->giftCardAmounts()->createMany([['people' => 1, 'amount' => 25], ['people' => 2, 'amount' => 100], ['people' => 3, 'amount' => 50]]);
        $called = fn (int $minute, ?string $idCheckedAt = null) => $this->household(dates: ['called_up_at' => "2027-12-18 08:0{$minute}", 'pickup_id_checked_at' => $idCheckedAt]);

        [$fifty, $hundred, $small] = [$called(1), $called(2), $called(3, '2027-12-18 08:30')];
        Child::factory()->for($fifty)->create();
        $fifty->householdMembers()->create(['first_name' => 'Gran', 'last_name' => 'Example', 'relationship' => 'Grandmother']);
        Child::factory()->for($hundred)->create();

        $list = Livewire::test(GiftCards::class)->assertCanSeeTableRecords([$small, $fifty, $hundred], inOrder: true);

        $this->assertSorts($list, 'gift_card_amount', [$small, $fifty, $hundred]);
        $list->callTableAction('backToCallingOrder')->assertCanSeeTableRecords([$small, $fifty, $hundred], inOrder: true);
    }

    public function test_videos_always_stay_in_the_order_they_play_in(): void
    {
        [$welcome, $carols] = [WaitingRoomVideo::factory()->create(['name' => 'Welcome']), WaitingRoomVideo::factory()->create(['name' => 'Carols'])];

        $list = Livewire::test(ManageWaitingRoomVideos::class);
        $this->assertNeverSorts($list, 'name', [$welcome, $carols]);

        $list->call('reorderTable', [$carols->id, $welcome->id])->assertCanSeeTableRecords([$carols, $welcome], inOrder: true);
    }
}
