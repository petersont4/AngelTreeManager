<?php

namespace Tests\Feature;

use App\Filament\Resources\Households\Pages\CreateHousehold;
use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\ProgramYears\Pages\CreateProgramYear;
use App\Models\Location;
use App\Models\ProgramYear;
use App\Models\StreetAddress;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Tests\TestCase;

class AddressSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Process::preventStrayProcesses();
        config(['services.addresses.zip_codes' => '410, 45202']);
        $this->actingAs(User::factory()->create()->assignRole('Administrator'));
    }

    /** Run the command with these lines as the download. */
    private function load(string $lines, int $exitCode = 0): void
    {
        Http::fake(['*' => Http::response(
            '<Prefix>release/</Prefix><Prefix>release/2026-12-16.0/</Prefix><Prefix>release/2026-11-18.0/</Prefix>',
        )]);
        Process::fake(function (PendingProcess $process) use ($lines, $exitCode) {
            preg_match("/TO '(.+)' \(FORMAT/", $process->command[3], $match);
            file_put_contents($match[1], $lines);

            return Process::result(errorOutput: $exitCode ? 'No connection' : '', exitCode: $exitCode);
        });
    }

    private function loadExamples(): void
    {
        $this->load(<<<'CSV'
            12,"OAK Street","SPRINGFIELD KY",KY,41001
            12,"OAK Street","SPRINGFIELD KY",KY,41001
            99,"OAK Street","SPRINGFIELD KY",KY,41001
            12,"ROYAL OAK Drive","FT EXAMPLE KY",KY,41002
            "12 -B","West 5TH Street West","SPRINGFIELD",KY,41001
            7,"MCEXAMPLE Lane","SPRINGFIELD",KY,41001
            8,"United States Highway 42","SPRINGFIELD",KY,41001
            9,"NO CITY Road",,KY,41001
            9,"NO CITY Road","<Null>",KY,41001
            10,"South FT EXAMPLE Avenue","SPRINGFIELD",KY,41001
            CSV);
        $this->artisan('app:load-addresses')->assertSuccessful();
    }

    /** @return list<array<string, mixed>> */
    private function suggestionsFor(string $typed): array
    {
        return $this->getJson(route('filament.admin.address-suggestions', ['typed' => $typed]))->assertOk()->json();
    }

    public function test_it_loads_the_newest_addresses_with_our_zip_codes_and_tidies_them(): void
    {
        $this->loadExamples();

        Process::assertRan(fn (PendingProcess $process) => str_contains($process->command[3], '/release/2026-12-16.0/')
            && str_contains($process->command[3], "(postcode >= '410' AND postcode < '410:') OR (postcode >= '45202' AND postcode < '45202:')"));
        $this->assertSame([
            '12 Oak Street, Springfield, KY 41001',
            '99 Oak Street, Springfield, KY 41001',
            '12 Royal Oak Drive, Fort Example, KY 41002',
            '12-b West 5th Street, Springfield, KY 41001',
            '7 McExample Lane, Springfield, KY 41001',
            '8 US Highway 42, Springfield, KY 41001',
            '10 South Fort Example Avenue, Springfield, KY 41001',
        ], StreetAddress::query()->orderBy('id')->get()->map(fn (StreetAddress $address) => "{$address->number} {$address->street}, {$address->city}, {$address->state} {$address->zip}")->all());
    }

    public function test_a_failed_download_keeps_the_old_addresses(): void
    {
        $this->loadExamples();

        $this->load('', exitCode: 1);
        $this->artisan('app:load-addresses')->expectsOutputToContain('nothing was changed. No connection')->assertFailed();

        $this->load('');
        $this->artisan('app:load-addresses')->expectsOutputToContain('no addresses for these zip codes')->assertFailed();

        $this->assertSame(7, StreetAddress::query()->count());
    }

    public function test_the_zip_codes_have_to_be_set(): void
    {
        foreach (['', '410; DROP', '4'] as $zipCodes) {
            config(['services.addresses.zip_codes' => $zipCodes]);
            $this->artisan('app:load-addresses')->expectsOutputToContain('ADDRESS_ZIP_CODES')->assertFailed();
        }
    }

    public function test_it_finds_an_address_however_it_is_written(): void
    {
        $this->loadExamples();
        $expected = ['address' => '12 Oak Street', 'city' => 'Springfield', 'state' => 'KY', 'zip' => '41001', 'number_is_known' => true];

        foreach (['12 Oak Street', '12 oak st.', '12 oak stre', '12 oak st, spring', '12  OAK 41001'] as $typed) {
            $this->assertSame([$expected], $this->suggestionsFor($typed), $typed);
        }

        $this->assertSame(['12-B West 5th Street'], array_column($this->suggestionsFor('12-b w 5th'), 'address'));
        $this->assertSame(['12 Royal Oak Drive'], array_column($this->suggestionsFor('12 royal oak ft example'), 'address'));
    }

    public function test_streets_that_start_with_what_was_typed_come_first(): void
    {
        $this->loadExamples();

        $this->assertSame(['12 Oak Street', '12 Royal Oak Drive'], array_column($this->suggestionsFor('12 oak'), 'address'));
    }

    public function test_it_keeps_a_number_that_is_not_in_the_list(): void
    {
        $this->loadExamples();

        $this->assertSame(
            [['address' => '14B Oak Street', 'city' => 'Springfield', 'state' => 'KY', 'zip' => '41001', 'number_is_known' => false]],
            $this->suggestionsFor('14b oak street'),
        );
    }

    public function test_there_is_nothing_to_suggest_without_a_house_number_a_street_or_a_list(): void
    {
        $this->assertSame([], $this->suggestionsFor('12 Oak Street'));

        $this->loadExamples();

        foreach (['Oak Street', '12', '5th Street', '12 %', '12 Nowhere Road'] as $typed) {
            $this->assertSame([], $this->suggestionsFor($typed), $typed);
        }
    }

    public function test_only_people_who_enter_addresses_can_search(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        $this->getJson(route('filament.admin.address-suggestions', ['typed' => '12 Oak']))->assertForbidden();

        auth()->logout();
        $this->getJson(route('filament.admin.address-suggestions', ['typed' => '12 Oak']))->assertUnauthorized();
    }

    public function test_picking_one_fills_in_the_household_and_leaves_address_2_alone(): void
    {
        ProgramYear::factory()->create()->makeCurrent();

        Livewire::test(CreateHousehold::class)
            ->assertSee('Overture Maps')
            ->fillForm(['address' => '12 oak', 'address_2' => 'Apt 4', 'city' => 'Elsewhere', 'zip' => '60000'])
            ->call('callSchemaComponentMethod', 'form.address', 'pickSuggestion', ['suggestion' => [
                'address' => '12 Oak Street', 'city' => 'Springfield', 'state' => 'KY', 'zip' => '41001',
            ]])
            ->assertSchemaStateSet([
                'address' => '12 Oak Street',
                'address_2' => 'Apt 4',
                'city' => 'Springfield',
                'state' => 'KY',
                'zip' => '41001',
            ]);
    }

    public function test_picking_one_fills_in_a_location_and_leaves_address_2_alone(): void
    {
        Livewire::test(CreateLocation::class)
            ->fillForm(['name' => 'Corner Store', 'address' => '12 oak', 'address_2' => 'Suite 4', 'city' => 'Elsewhere', 'zip' => '60000'])
            ->call('callSchemaComponentMethod', 'form.address', 'pickSuggestion', ['suggestion' => [
                'address' => '12 Oak Street', 'city' => 'Springfield', 'state' => 'KY', 'zip' => '41001',
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('locations', [
            'name' => 'Corner Store', 'address' => '12 Oak Street', 'address_2' => 'Suite 4', 'city' => 'Springfield', 'state' => 'KY', 'zip' => '41001',
        ]);
    }

    public function test_picking_one_works_in_the_popup_of_the_yearly_setup(): void
    {
        Livewire::test(CreateProgramYear::class)
            ->mountAction(TestAction::make('createOption')->schemaComponent('locations'))
            ->fillForm(['name' => 'Corner Store', 'address' => '12 oak'])
            ->call('callSchemaComponentMethod', 'mountedActionSchema0.address', 'pickSuggestion', ['suggestion' => [
                'address' => '12 Oak Street', 'city' => 'Springfield', 'state' => 'KY', 'zip' => '41001',
            ]])
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $this->assertSame('12 Oak Street, Springfield, KY 41001', Location::query()->sole()->full_address);
    }
}
