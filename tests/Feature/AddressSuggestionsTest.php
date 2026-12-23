<?php

namespace Tests\Feature;

use App\Filament\Resources\Families\Pages\CreateFamily;
use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Models\ProgramYear;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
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
        $this->actingAs(User::factory()->create()->assignRole('Administrator'));
    }

    /** @return array<string, mixed> */
    private function place(array $properties): array
    {
        return [
            'type' => 'Feature',
            'geometry' => ['type' => 'Point', 'coordinates' => [-89.6543, 39.7817]],
            'properties' => ['city' => 'Springfield', 'state' => 'Illinois', 'postcode' => '62701', 'countrycode' => 'US', ...$properties],
        ];
    }

    private function answerWith(array ...$places): void
    {
        Http::fake(['photon.example/*' => Http::response(['features' => $places])]);
    }

    private function suggestionsFor(string $typed): array
    {
        return $this->getJson(route('filament.admin.address-suggestions', ['typed' => $typed]))->assertOk()->json();
    }

    public function test_it_suggests_addresses_with_a_two_letter_state(): void
    {
        $this->answerWith($this->place(['housenumber' => '12', 'street' => 'Oak Street']));

        $this->assertSame([[
            'address' => '12 Oak Street',
            'city' => 'Springfield',
            'state' => 'IL',
            'zip' => '62701',
            'number_is_known' => true,
            'latitude' => 39.7817,
            'longitude' => -89.6543,
        ]], $this->suggestionsFor('12 oak st'));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://photon.example/api?q=12+oak+st&limit=10&lang=en&countrycode=US&layer=house&layer=street');
    }

    public function test_it_keeps_the_typed_number_when_only_the_street_is_known(): void
    {
        $this->answerWith(
            $this->place(['osm_key' => 'highway', 'name' => 'Oak Street']),
            $this->place(['osm_key' => 'highway', 'name' => 'Oak Street']), // Streets are often in pieces.
            $this->place(['housenumber' => '99', 'street' => 'Oak Street', 'postcode' => '62702']),
        );

        $suggestions = $this->suggestionsFor('12B Oak St');

        $this->assertSame(['12B Oak Street', '12B Oak Street'], array_column($suggestions, 'address'));
        $this->assertSame(['62701', '62702'], array_column($suggestions, 'zip'));
        $this->assertSame([false, false], array_column($suggestions, 'number_is_known'));
    }

    public function test_a_known_house_comes_first_and_replaces_its_street(): void
    {
        $this->answerWith(
            $this->place(['osm_key' => 'highway', 'name' => 'Oak Street', 'postcode' => '62709']),
            $this->place(['osm_key' => 'highway', 'name' => 'Oak Street', 'city' => 'Peoria']),
            $this->place(['housenumber' => '12', 'street' => 'Oak Street']),
        );

        $this->assertSame(['Springfield', 'Peoria'], array_column($this->suggestionsFor('12 Oak'), 'city'));
    }

    public function test_a_street_alone_is_not_an_address(): void
    {
        $this->answerWith($this->place(['osm_key' => 'highway', 'name' => '5th Avenue']));

        $this->assertSame([], $this->suggestionsFor('5th Avenue'));
    }

    #[TestWith([500])]
    #[TestWith([429])]
    #[TestWith([null])]
    public function test_there_are_no_suggestions_for_a_minute_when_the_service_fails(?int $status): void
    {
        Http::fake(['*' => $status ? Http::response('', $status) : Http::failedConnection()]);

        $this->assertSame([], $this->suggestionsFor('12 Oak Street'));
        $this->assertSame([], $this->suggestionsFor('12 Oak Street S'));
        Http::assertSentCount(1);

        $this->travel(61)->seconds();
        $this->suggestionsFor('12 Oak Street S');
        Http::assertSentCount(2);
    }

    public function test_it_can_be_turned_off(): void
    {
        config(['services.address_search.url' => '']);

        $this->assertSame([], $this->suggestionsFor('12 Oak Street'));
        Http::assertNothingSent();
    }

    public function test_only_people_who_enter_addresses_can_search(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        $this->getJson(route('filament.admin.address-suggestions', ['typed' => '12 Oak']))->assertForbidden();

        auth()->logout();
        $this->getJson(route('filament.admin.address-suggestions', ['typed' => '12 Oak']))->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_picking_one_fills_in_the_family_and_leaves_address_2_alone(): void
    {
        ProgramYear::factory()->create()->makeCurrent();

        Livewire::test(CreateFamily::class)
            ->assertSee('OpenStreetMap contributors')
            ->fillForm(['address' => '12 oak', 'address_2' => 'Apt 4', 'zip' => '60000'])
            ->call('callSchemaComponentMethod', 'form.address', 'pickSuggestion', ['suggestion' => [
                'address' => '12 Oak Street', 'city' => 'Springfield', 'state' => 'IL', 'zip' => '',
                'latitude' => 39.7817, 'longitude' => -89.6543,
            ]])
            ->assertSchemaStateSet([
                'address' => '12 Oak Street',
                'address_2' => 'Apt 4',
                'city' => 'Springfield',
                'state' => 'IL',
                'zip' => null, // The suggestion had none, and the old one may be wrong.
            ]);

        // From now on, addresses around there come first.
        $this->answerWith();
        $this->suggestionsFor('14 Oak Street');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '&lat=39.8&lon=-89.7&'));
    }

    public function test_picking_one_fills_in_a_location_in_one_box(): void
    {
        Livewire::test(CreateLocation::class)
            ->fillForm(['name' => 'Corner Store', 'address' => '12 oak'])
            ->call('callSchemaComponentMethod', 'form.address', 'pickSuggestion', ['suggestion' => [
                'address' => '12 Oak Street', 'city' => 'Springfield', 'state' => 'IL', 'zip' => '62701',
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('locations', ['name' => 'Corner Store', 'address' => '12 Oak Street, Springfield, IL 62701']);
    }
}
