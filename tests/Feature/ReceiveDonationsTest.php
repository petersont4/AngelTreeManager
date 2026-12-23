<?php

namespace Tests\Feature;

use App\Filament\Pages\ReceiveDonations;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\Household;
use App\Models\Location;
use App\Models\PaperForm;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use App\Models\Wish;
use App\Support\Barcode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiveDonationsTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    private Location $mall;

    private Location $bank;

    private Wish $wish;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-12-01 10:00');
        $this->actingAs(User::factory()->create(['name' => 'Sam O\'Staff'])->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027]);
        $this->year->makeCurrent();
        $this->mall = Location::factory()->create(['name' => 'Mall']);
        $this->bank = Location::factory()->create(['name' => 'Bank']);
        $this->year->locations()->attach([$this->mall->id, $this->bank->id]);

        $household = Household::factory()->for($this->year)->create(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Secretname']);
        $household->forceFill(['completed_at' => now(), 'pickup_at' => '2027-12-18 09:00'])->save();
        $child = $household->children()->create(['first_name' => 'Ana', 'last_name' => 'Secretname', 'birthday' => '2021-03-04', 'gender' => 'girl', 'shirt_size' => 'Youth S']);
        $this->wish = $child->wishes()->create(['position' => 1, 'description' => 'Art set']);
        $child->wishes()->create(['position' => 2, 'description' => 'Soccer ball']);
    }

    /** Print the tag, and give the code on the paper. */
    private function print(?Location $location = null): string
    {
        return PrintRun::start($this->year, $location ?? $this->mall, auth()->user(), Wish::findMany([$this->wish->id]))
            ->wishes()->sole()->pivot->tag_code;
    }

    public function test_a_complete_gift_is_received_and_the_camera_opens_for_the_next_tag(): void
    {
        $code = $this->print();

        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $code)
            ->assertSee(['27001-0001', 'Art set', 'Girl, age 6', 'Youth S', 'Complete', 'Needs reprinted'])
            ->assertDontSee(['Soccer ball', 'Secretname', 'Maria', 'Ana'])
            ->call('complete')
            ->assertDispatched('resume-scanner')
            ->assertSet('code', '')
            ->assertSee('27001-0001, Art set: complete.');

        $this->assertSame('Sam O\'Staff', $this->wish->receivedStep()->user->name);
        Livewire::test(ListTags::class)
            ->assertTableColumnStateSet('returned', 'Returned', $this->wish)
            ->filterTable('returned', 'needsReprint')->assertCanNotSeeTableRecords([$this->wish])
            ->filterTable('returned', 'received')->assertCanSeeTableRecords([$this->wish]);
    }

    public function test_a_tag_that_needs_a_reprint_can_be_found_and_still_be_completed(): void
    {
        $code = $this->print();

        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', strtolower(Barcode::readable($code)))
            ->call('needsReprint')
            ->assertSee('27001-0001, Art set: marked as needing a reprint.');

        Livewire::test(ListTags::class)
            ->assertTableColumnStateSet('returned', 'Needs reprinted', $this->wish)
            ->filterTable('returned', 'needsReprint')
            ->assertCanSeeTableRecords([$this->wish])
            ->assertCountTableRecords(1);

        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $code)
            ->assertSee(['This tag is waiting to be reprinted', 'Marked Dec 1, 10:00 AM by Sam O\'Staff'])
            ->assertDontSeeHtml('wire:click="needsReprint"')
            ->call('complete');
        $this->assertNotNull($this->wish->fresh()->receivedStep());
    }

    public function test_a_received_tag_is_not_counted_twice_and_can_be_undone(): void
    {
        $code = $this->print();
        Livewire::test(ReceiveDonations::class)->call('lookUp', $code)->call('complete');

        $page = Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $code)
            ->assertSee(['This gift was already received', 'Dec 1, 10:00 AM, by Sam O\'Staff. It is not counted again.'])
            ->assertDontSeeHtml('wire:click="complete"')
            ->call('complete')
            ->assertNotDispatched('resume-scanner');
        $this->assertDatabaseCount('tag_steps', 1);

        $page->call('undo')->assertSeeHtml('wire:click="complete"');
        $this->assertNull($this->wish->fresh()->receivedStep());
    }

    public function test_a_replaced_tag_says_so_and_the_gift_can_still_be_received(): void
    {
        $old = $this->print();
        $this->travel(1)->days();
        $new = $this->print($this->bank);

        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $old)
            ->assertSee(['This tag was replaced', 'It was printed again on Dec 2, 10:00 AM for Bank', 'Receive the gift anyway'])
            ->assertDontSeeHtml('wire:click="needsReprint"')
            ->call('needsReprint');
        $this->assertDatabaseCount('tag_steps', 0);

        Livewire::test(ReceiveDonations::class)->call('lookUp', $old)->call('complete');
        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $new)
            ->assertSee(['This gift was already received', 'with another copy of this tag']);
    }

    public function test_a_tag_from_a_cancelled_printing_says_so(): void
    {
        $code = $this->print();
        PrintRun::sole()->cancel();

        Livewire::test(ReceiveDonations::class)
            ->call('lookUp', $code)
            ->assertSee(['The printing of this tag was cancelled', 'Receive the gift anyway'])
            ->call('complete');
        $this->assertNotNull($this->wish->receivedStep());
    }

    public function test_other_codes_are_explained_and_nothing_is_marked(): void
    {
        $bag = PrintRun::startBags($this->year, auth()->user(), Household::query()->get())->households()->sole()->pivot->tag_code;
        PaperForm::createBatch(1);
        $lastYears = $this->print();
        ProgramYear::factory()->create(['year' => 2028])->makeCurrent();

        foreach ([
            $bag => 'bag tag, not a gift tag',
            PaperForm::sole()->code => 'appointment card, not a gift tag',
            $lastYears => 'This gift tag is from 2027',
            'https://example.com/some/long/address' => 'not the code of a gift tag',
            '--' => 'not the code of a gift tag',
        ] as $code => $text) {
            Livewire::test(ReceiveDonations::class)
                ->call('lookUp', $code)
                ->assertSee([$text, 'Nothing was marked.'])
                ->call('complete')
                ->call('needsReprint')
                ->call('undo')
                ->call('next')
                ->assertDontSee($text)
                ->assertDispatched('resume-scanner');
        }

        $this->assertDatabaseCount('tag_steps', 0);
    }

    public function test_it_needs_its_own_permission(): void
    {
        $this->get('/receive-donations')->assertOk()->assertSee('Scan gift tags');

        $this->actingAs(User::factory()->create()->givePermissionTo('locations.view'));
        $this->get('/receive-donations')->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Receiver')->givePermissionTo('donations.receive')));
        $this->get('/receive-donations')->assertOk();
        $this->get('/tags')->assertForbidden();
    }

    public function test_it_opens_without_a_current_year(): void
    {
        $this->year->forceFill(['is_current' => false])->save();

        $this->get('/receive-donations')->assertOk()->assertSee('There is no current program year');
    }
}
