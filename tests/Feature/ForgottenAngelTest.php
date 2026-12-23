<?php

namespace Tests\Feature;

use App\Enums\Gender;
use App\Enums\Permission;
use App\Filament\OpenPrintRun;
use App\Filament\Pages\BagReady;
use App\Filament\Pages\CheckIn;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ReceiveDonations;
use App\Filament\Pages\TagsNotReturned;
use App\Filament\Resources\ForgottenAngels\ForgottenAngelResource;
use App\Filament\Resources\ForgottenAngels\Pages\ListForgottenAngels;
use App\Filament\Resources\PrintRuns\Pages\ListPrintRuns;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Filament\TopSearch;
use App\Filament\Widgets\ForgottenAngelsStillOut;
use App\Livewire\ScanToFind;
use App\Models\ForgottenAngel;
use App\Models\ForgottenAngelTag;
use App\Models\Location;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ForgottenAngelTest extends TestCase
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

        $this->travelTo('2027-12-01 10:00');
        $this->actingAs(User::factory()->create(['name' => 'Sam Staff'])->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);
        $this->bank = Location::factory()->create(['name' => 'Bank']);
        $this->year->locations()->attach([$this->mall->id, $this->bank->id]);
    }

    /** @param  array<string, mixed>  $details */
    private function print(int $copies = 1, array $details = [], ?Location $location = null): PrintRun
    {
        return PrintRun::startForgottenAngels(
            $this->year,
            $location ?? $this->mall,
            auth()->user(),
            [...['gender' => 'girl', 'age' => '6 to 8', 'wish' => 'Art set'], ...$details],
            $copies,
        );
    }

    private function tag(?PrintRun $run = null): ForgottenAngelTag
    {
        return ($run ?? $this->print())->forgottenAngel->tags->first();
    }

    public function test_staff_can_print_copies_for_a_location(): void
    {
        $page = Livewire::test(ListForgottenAngels::class)
            ->callAction('printForgottenAngels', [
                'gender' => 'girl', 'age' => '6 to 8', 'wish' => 'Art set',
                'location_id' => $this->mall->id, 'copies' => 4,
            ])
            ->assertHasNoFormErrors();

        $run = PrintRun::query()->sole();
        $page->assertJs(OpenPrintRun::script($run));
        $this->assertTrue($run->location->is($this->mall));
        $this->assertTrue($run->user->is(auth()->user()));

        $codes = $run->forgottenAngel->tags->pluck('tag_code');
        $this->assertCount(4, $codes->unique());
        $this->assertMatchesRegularExpression('/^FA[2-9A-Z]{8}$/', $codes[0]);

        $sheets = $this->get(route('filament.admin.print-runs.sheets', $run))
            ->assertOk()
            ->assertSee('2 sheets')
            ->assertSeeInOrder(['Forgotten Angel', 'Girl, 6 to 8', 'Art set'])
            ->assertDontSee('Shirt');
        $this->assertSame(4, substr_count($sheets->content(), '<article class="tag"'));

        Livewire::test(ListPrintRuns::class)->assertSee('4 Forgotten Angel tags')->assertSee('Mall');
        // The other tags still print with their number and sizes, see TagPrintingTest.
        Livewire::test(ListTags::class)->assertCountTableRecords(0);
    }

    public function test_gender_can_be_left_out(): void
    {
        Livewire::test(ListForgottenAngels::class)
            ->callAction('printForgottenAngels', ['age' => '7', 'wish' => 'Puzzle', 'location_id' => $this->mall->id, 'copies' => 1])
            ->assertHasNoFormErrors();

        $angel = ForgottenAngel::query()->sole();
        $this->assertNull($angel->gender);
        $this->assertSame('Age 7', $angel->person());
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('mistakes')]
    public function test_mistakes_are_pointed_out(array $data, string $field): void
    {
        Livewire::test(ListForgottenAngels::class)
            ->callAction('printForgottenAngels', [
                'age' => '6', 'wish' => 'Art set', 'location_id' => $this->mall->id, 'copies' => 1, ...$data,
            ])
            ->assertHasFormErrors([$field]);

        $this->assertDatabaseEmpty('print_runs');
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function mistakes(): array
    {
        return [
            'no age' => [['age' => null], 'age'],
            'an age that does not fit' => [['age' => 'between six and eight years old'], 'age'],
            'a long wish' => [['wish' => 'A very big art set'], 'wish'],
            'no location' => [['location_id' => null], 'location_id'],
            'no copies' => [['copies' => 0], 'copies'],
        ];
    }

    #[DataProvider('people')]
    public function test_who_it_is_for_in_words(?Gender $gender, string $age, string $words): void
    {
        $this->assertSame($words, (new ForgottenAngel(['gender' => $gender, 'age' => $age]))->person());
    }

    /** @return list<array{?Gender, string, string}> */
    public static function people(): array
    {
        return [
            [Gender::Girl, '6 to 8', 'Girl, 6 to 8'],
            [Gender::Boy, 'Teen', 'Boy, Teen'],
            [null, '6 to 8', 'Age 6 to 8'],
            [null, '7', 'Age 7'],
            [null, 'under 1', 'Under 1'],
        ];
    }

    public function test_more_can_be_printed_of_an_earlier_one(): void
    {
        $angel = $this->print()->forgottenAngel;

        Livewire::test(ListForgottenAngels::class)
            ->mountTableAction('printMore', $angel)
            ->assertTableActionDataSet(['gender' => Gender::Girl->value, 'age' => '6 to 8', 'wish' => 'Art set', 'location_id' => $this->mall->id])
            ->setTableActionData(['location_id' => $this->bank->id, 'copies' => 2])
            ->callMountedTableAction()
            ->assertHasNoFormErrors();

        $new = ForgottenAngel::query()->latest('id')->first();
        $this->assertFalse($new->is($angel));
        $this->assertSame(['Girl, 6 to 8', 'Art set', 2], [$new->person(), $new->wish, $new->tags->count()]);
        $this->assertTrue($new->printRun->location->is($this->bank));
    }

    public function test_a_gift_is_received_and_that_can_be_undone(): void
    {
        $run = $this->print(2);
        $tag = $this->tag($run);

        $page = Livewire::test(ReceiveDonations::class)
            ->call('lookUp', strtolower($tag->tag_code))
            ->assertSee('Forgotten Angel')
            ->assertSee('Girl, 6 to 8')
            ->assertSee('Received')
            ->assertDontSee('Needs reprinted')
            ->call('complete')
            ->assertSee('Forgotten Angel, Art set: received.');

        $tag->refresh();
        $this->assertTrue($tag->received_at->is(now()));
        $this->assertTrue($tag->receivedBy->is(auth()->user()));

        // Only this copy, and only once.
        Livewire::test(ListForgottenAngels::class)->assertSee('1 of 2');
        $this->assertFalse($tag->receive(User::factory()->create()));
        $page->call('lookUp', $tag->tag_code)->assertSee('already received')->assertSee('by Sam Staff')
            ->call('undo')->assertDontSee('already received');

        $this->assertNull($tag->refresh()->received_at);
        $this->assertNull($tag->received_by);
    }

    public function test_a_tag_from_a_cancelled_printing_can_still_be_received(): void
    {
        $run = $this->print();
        $run->cancel();

        Livewire::test(ListForgottenAngels::class)->assertSee('Cancelled');
        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $this->tag($run)->tag_code)
            ->assertSee('The printing of this tag was cancelled')
            ->call('complete');

        $this->assertNotNull($this->tag($run)->refresh()->received_at);
        Livewire::test(ListForgottenAngels::class)->assertSee('1 of 1');
    }

    public function test_earlier_years_are_history(): void
    {
        $tag = $this->tag();
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();

        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $tag->tag_code)
            ->assertSee('This gift tag is from 2027, not from the current year.')
            ->call('complete');

        $this->assertNull($tag->refresh()->received_at);
        Livewire::test(ListForgottenAngels::class)->assertCanNotSeeTableRecords([$tag->forgottenAngel]);
        Livewire::test(TagsNotReturned::class)->assertDontSee('Forgotten Angel tags');
    }

    public function test_tags_still_out_are_listed_under_their_location(): void
    {
        $mall = $this->print(3);
        $this->tag($mall)->receive(auth()->user());
        $bank = $this->print(1, ['gender' => null, 'wish' => 'Puzzle'], $this->bank);
        $back = $this->print(1, ['wish' => 'Doll']);
        $this->tag($back)->receive(auth()->user());
        $this->print(1, ['wish' => 'Basketball'])->cancel();

        Livewire::test(TagsNotReturned::class)
            ->assertSee('2027: 0 tags still out, plus 3 Forgotten Angel tags')
            ->assertSeeLivewire(ForgottenAngelsStillOut::class);

        Livewire::test(ForgottenAngelsStillOut::class)
            ->assertCanSeeTableRecords([$bank->forgottenAngel, $mall->forgottenAngel], inOrder: true)
            ->assertCountTableRecords(2)
            ->assertSeeInOrder(['Bank', 'Puzzle', '1 of 1', 'Mall', 'Art set', '2 of 3']);

        $this->get(Dashboard::getUrl())->assertOk()->assertDontSeeLivewire(ForgottenAngelsStillOut::class);
    }

    public function test_nothing_extra_is_shown_when_none_are_out(): void
    {
        Livewire::test(TagsNotReturned::class)
            ->assertSee('2027: 0 tags still out')
            ->assertDontSee('plus')
            ->assertDontSeeLivewire(ForgottenAngelsStillOut::class);
    }

    public function test_scanning_one_in_another_place_says_what_it_is(): void
    {
        $code = $this->tag()->tag_code;

        Livewire::test(BagReady::class)->call('scan', $code)->assertSee('That is a Forgotten Angel tag, for a spare gift.');
        Livewire::test(CheckIn::class)->call('scan', $code)->assertSet('result.title', 'That is a Forgotten Angel tag, for a spare gift');
    }

    public function test_it_can_be_found_by_its_code(): void
    {
        $tag = $this->tag();
        $other = $this->print(1, ['wish' => 'Puzzle']);
        $url = ForgottenAngelResource::getUrl(parameters: ['search' => $tag->tag_code]);

        Livewire::test(ScanToFind::class)->call('goToCode', $tag->tag_code)->assertRedirect($url);

        $results = (new TopSearch)->getResults($tag->tag_code)->getCategories();
        $this->assertSame($url, $results['Forgotten Angel tags']->first()->url);

        Livewire::withQueryParams(['search' => $tag->tag_code])->test(ListForgottenAngels::class)
            ->assertCanSeeTableRecords([$tag->forgottenAngel])
            ->assertCanNotSeeTableRecords([$other->forgottenAngel]);
        Livewire::test(ListForgottenAngels::class)->searchTable('puzz')->assertCanSeeTableRecords([$other->forgottenAngel])->assertCountTableRecords(1);
    }

    public function test_access_is_the_same_as_for_other_tags(): void
    {
        $tag = $this->tag();
        $acting = fn (Permission ...$permissions) => $this->actingAs(User::factory()->create()->givePermissionTo($permissions));

        $acting(Permission::ViewTags);
        Livewire::test(ListForgottenAngels::class)->assertOk()->assertActionHidden('printForgottenAngels')
            ->assertTableActionHidden('printMore', $tag->forgottenAngel)->assertTableActionHidden('sheets', $tag->forgottenAngel);

        $acting(Permission::ReceiveDonations);
        $this->get(ForgottenAngelResource::getUrl())->assertForbidden();
        Livewire::test(ScanToFind::class)->call('goToCode', $tag->tag_code)->assertNoRedirect()->assertNotified();
        Livewire::test(ReceiveDonations::class)->call('lookUp', $tag->tag_code)->call('complete');
        $this->assertNotNull($tag->refresh()->received_at);
    }

    public function test_tags_made_with_two_ages_keep_them(): void
    {
        $migration = require database_path('migrations/2026_12_27_200000_replace_ages_of_forgotten_angels_with_one_text.php');
        $angels = collect(['6 to 8', '7', 'under 1'])->map(fn (string $age) => $this->print(1, ['age' => $age])->forgottenAngel);

        $migration->down();
        $this->assertEquals([[6, 8], [7, null], [0, null]], DB::table('forgotten_angels')->orderBy('id')->get()->map(fn ($angel) => [$angel->age_from, $angel->age_to])->all());

        $migration->up();
        $this->assertSame(['6 to 8', '7', 'under 1'], $angels->map(fn (ForgottenAngel $angel) => $angel->refresh()->age)->all());
    }
}
