<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Filament\Resources\Families\FamilyResource;
use App\Filament\Resources\Tags\TagResource;
use App\Filament\TopSearch;
use App\Livewire\ScanToFind;
use App\Models\Family;
use App\Models\Location;
use App\Models\PaperForm;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use App\Models\Wish;
use App\Support\Barcode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TopSearchTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private Location $mall;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-11-25 10:00');
        $this->actingAs(User::factory()->create(['name' => 'Sam Staff'])->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);

        $this->family = $this->family($this->year, 'Maria', 'Ben');
        $this->family($this->year, 'Paula', 'Zoe');
    }

    private function family(ProgramYear $year, string $guardian, string $child): Family
    {
        $family = Family::factory()->for($year)->create(['guardian_first_name' => $guardian, 'guardian_last_name' => 'Example', 'phone' => null]);
        $child = $family->children()->create(['first_name' => $child, 'last_name' => 'Sample']);
        $child->wishes()->create(['position' => 1, 'description' => 'Art set']);
        $child->wishes()->create(['position' => 2, 'description' => 'Soccer ball']);
        $family->forceFill(['completed_at' => now()])->save();

        return $family;
    }

    /** Someone who only has these permissions. */
    private function actingWith(Permission ...$permissions): void
    {
        $role = Role::findOrCreate('Test level')->syncPermissions($permissions);
        $this->actingAs(User::factory()->create(['name' => 'Tess Tester'])->assignRole($role));
    }

    private function printTag(): string
    {
        return PrintRun::start($this->year, $this->mall, auth()->user(), Wish::query()->whereKey($this->tag()->id)->get())
            ->wishes->first()->pivot->tag_code;
    }

    private function printBag(): string
    {
        return PrintRun::startBags($this->year, auth()->user(), Family::query()->whereKey($this->family->id)->get())
            ->families->first()->pivot->tag_code;
    }

    private function tag(): Wish
    {
        return $this->family->children->first()->wishes->first();
    }

    private function familyUrl(): string
    {
        return FamilyResource::getUrl('view', ['record' => $this->family]);
    }

    /** @return array<string, list<string>> the titles found, by group */
    private function search(string $search): array
    {
        return app(TopSearch::class)->getResults($search)->getCategories()
            ->map(fn ($results) => collect($results)->map(fn (GlobalSearchResult $result) => (string) $result->title)->values()->all())
            ->filter()
            ->all();
    }

    private function firstResult(string $group, string $search): GlobalSearchResult
    {
        return app(TopSearch::class)->getResults($search)->getCategories()[$group]->first();
    }

    public function test_it_finds_numbers(): void
    {
        $everything = [
            'Children' => ['Ben Sample'],
            'Families' => ['Family 27001'],
            'Tags' => ['Tag for 27001-0001', 'Tag for 27001-0001'],
        ];

        $this->assertSame($everything, $this->search('27001'));
        $this->assertSame($everything, $this->search('27001-0001'));
        $this->assertSame([], $this->search('27001-0002'));
    }

    public function test_it_finds_everyone_in_a_household(): void
    {
        $this->family->householdMembers()->create(['first_name' => 'Rosa', 'last_name' => 'Grande']);

        $this->assertSame(['Families' => ['Family 27001']], $this->search('maria exa'));
        $this->assertSame(['Families' => ['Family 27001']], $this->search('rosa grande'));
        $this->assertSame(['Children' => ['Ben Sample'], 'Families' => ['Family 27001']], $this->search('ben'));
        $this->assertSame(
            ['Guardian' => 'Maria Example', 'Children' => 'Ben Sample', 'Others' => 'Rosa Grande'],
            $this->firstResult('Families', 'rosa')->details,
        );
    }

    public function test_it_finds_printed_codes(): void
    {
        $tag = $this->printTag();
        $bag = $this->printBag();
        $card = PaperForm::query()->firstWhere('batch', PaperForm::createBatch(1));
        $card->giveTo($this->family);

        foreach ([$tag, Barcode::readable($tag), strtolower($tag)] as $code) {
            $this->assertSame(['Tags' => ['Tag for 27001-0001']], $this->search($code));
        }

        $this->assertSame(['Families' => ['Family 27001']], $this->search($bag));
        $this->assertSame(['Families' => ['Family 27001']], $this->search($card->code));
    }

    public function test_a_code_that_looks_like_a_huge_number_can_be_searched(): void
    {
        $this->printTag();
        DB::table('print_run_wish')->update(['tag_code' => 'K7QM5E9X']);

        $this->assertSame(['Tags' => ['Tag for 27001-0001']], $this->search('K7QM-5E9X'));
    }

    public function test_children_and_tags_open_the_familys_registration(): void
    {
        $this->assertSame($this->familyUrl(), $this->firstResult('Children', 'ben')->url);
        $this->assertSame($this->familyUrl(), $this->firstResult('Families', 'ben')->url);
        $this->assertSame($this->familyUrl(), $this->firstResult('Tags', '27001')->url);
        $this->get($this->familyUrl())->assertOk();
    }

    public function test_an_old_code_says_that_it_was_replaced(): void
    {
        $oldTag = $this->printTag();
        $oldBag = $this->printBag();
        $this->assertArrayNotHasKey('Note', $this->firstResult('Tags', $oldTag)->details);

        $this->travelTo('2027-12-03 10:00');
        $newTag = $this->printTag();
        $newBag = $this->printBag();

        $note = 'This is an old tag. It was printed again on Dec 3, 2027.';
        $this->assertSame($note, $this->firstResult('Tags', $oldTag)->details['Note']);
        $this->assertSame($note, $this->firstResult('Families', $oldBag)->details['Note']);
        $this->assertArrayNotHasKey('Note', $this->firstResult('Tags', $newTag)->details);
        $this->assertArrayNotHasKey('Note', $this->firstResult('Families', $newBag)->details);

        PrintRun::latest('id')->firstWhere('location_id', $this->mall->id)->cancel();

        $this->assertSame('This tag\'s printing was cancelled.', $this->firstResult('Tags', $newTag)->details['Note']);
        $this->assertArrayNotHasKey('Note', $this->firstResult('Tags', $oldTag)->details);
    }

    public function test_only_the_current_year_is_searched(): void
    {
        $code = $this->printTag();
        $bag = $this->printBag();
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();

        foreach (['27001', '27001-0001', 'maria', 'ben', $code, $bag] as $search) {
            $this->assertSame([], $this->search($search));
            Livewire::test(ScanToFind::class)->call('goToCode', $search)->assertNoRedirect();
        }
    }

    public function test_it_works_before_there_is_a_current_year(): void
    {
        $this->year->forceFill(['is_current' => false])->save();

        $this->assertSame([], $this->search('maria'));
        Livewire::test(ScanToFind::class)->call('goToCode', 'APMTAAAAAAAA')->assertNoRedirect();
    }

    public function test_it_finds_locations_users_and_settings(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Ada Admin'])->assignRole('Administrator'));

        $this->assertSame(['Locations' => ['Mall']], $this->search('mall'));
        $this->assertSame(['Users' => ['Sam Staff']], $this->search('sam staff'));
        $this->assertSame(['Settings' => ['Program years']], $this->search('yearly setup'));
        $this->assertSame(['Settings' => ['Permission levels']], $this->search('permission level'));
        $this->assertSame(['Settings' => ['Program year: 2027']], $this->search('2027'));
        $this->assertSame(['Settings' => ['Permission level: Volunteer']], $this->search('volunteer'));
        $this->assertSame(['Settings' => ['Paper measurements']], $this->search('paper'));
        $this->assertSame(['Settings' => ['Colors', 'Default colors']], $this->search('colors'));
        $this->assertSame(['Settings' => ['Your account']], $this->search('password'));

        foreach (['yearly setup', 'permission level', '2027', 'volunteer', 'administrator', 'paper', 'colors', 'default colors', 'password'] as $search) {
            $this->get($this->firstResult('Settings', $search)->url)->assertOk();
        }
    }

    public function test_people_only_find_what_they_may_see(): void
    {
        $tag = $this->printTag();
        $bag = $this->printBag();

        $this->actingWith(Permission::ViewLocations, Permission::ViewProgramYears);
        foreach (['27001', 'ben', 'sam', 'permission', 'paper', $tag, $bag] as $search) {
            $this->assertSame([], $this->search($search));
        }
        $this->get($this->firstResult('Locations', 'mall')->url)->assertOk()->assertSee('Mall');
        $this->get($this->firstResult('Settings', '2027')->url)->assertOk()->assertSee('2027');

        $this->actingWith(Permission::ViewFamilies);
        $this->assertSame(['Children' => ['Ben Sample'], 'Families' => ['Family 27001']], $this->search('27001'));
        $this->assertSame([], $this->search($tag));

        $this->actingWith(Permission::ViewTags);
        $this->assertSame([], $this->search('ben'));
        $this->assertSame([], $this->search($bag));
        $this->assertSame(['Tags' => ['Tag for 27001-0001']], $this->search($tag));
        // Without access to families, a tag opens the Tags list.
        $url = TagResource::getUrl(parameters: ['search' => '27001-0001']);
        $this->assertSame($url, $this->firstResult('Tags', $tag)->url);
        $this->get($url)->assertOk()->assertSee('27001-0001')->assertDontSee('27002-0002');
    }

    public function test_the_search_bar_shows_the_groups(): void
    {
        Livewire::test(GlobalSearch::class)
            ->set('search', '27001')
            ->assertSeeInOrder(['Children', 'Ben Sample', 'Families', 'Family 27001', 'Tags', 'Tag for 27001-0001'])
            ->assertDontSee('Locations')
            ->set('search', 'nobody')
            ->assertSee('No search results found');
    }

    public function test_scanning_goes_straight_to_the_family(): void
    {
        $card = PaperForm::query()->firstWhere('batch', PaperForm::createBatch(1));
        $card->giveTo($this->family);

        foreach ([$this->printTag(), $this->printBag(), $card->code] as $code) {
            Livewire::test(ScanToFind::class)
                ->call('goToCode', $code)
                ->assertRedirect($this->familyUrl())
                ->assertNotNotified();
        }
    }

    public function test_scanning_an_old_tag_warns_and_still_opens_the_family(): void
    {
        $old = $this->printTag();
        $this->printTag();

        Livewire::test(ScanToFind::class)
            ->call('goToCode', $old)
            ->assertRedirect($this->familyUrl())
            ->assertNotified('This is an old tag. It was printed again on Nov 25, 2027.');
    }

    public function test_scanning_says_when_nothing_was_found(): void
    {
        $tag = $this->printTag();
        $bag = $this->printBag();
        $unused = PaperForm::query()->firstWhere('batch', PaperForm::createBatch(1))->code;

        // Names and numbers are for the search bar, not for scanning.
        foreach (['https://example.com', 'maria', '27001', '', $unused] as $code) {
            Livewire::test(ScanToFind::class)->call('goToCode', $code)
                ->assertNoRedirect()
                ->assertNotified('Nothing was found for that code');
        }

        $this->actingWith(Permission::ViewLocations);

        foreach ([$tag, $bag] as $code) {
            Livewire::test(ScanToFind::class)->call('goToCode', $code)
                ->assertNoRedirect()
                ->assertNotified('Nothing was found for that code');
        }
    }

    public function test_the_scan_button_is_on_every_page(): void
    {
        $this->get('/')->assertOk()->assertSeeLivewire(ScanToFind::class);
    }

    public function test_people_with_one_kind_of_access_still_get_the_search_bar(): void
    {
        foreach ([Permission::ViewTags, Permission::ViewFamilies] as $permission) {
            $this->actingWith($permission);
            $this->get('/')->assertOk()->assertSeeLivewire(GlobalSearch::class);
        }
    }
}
