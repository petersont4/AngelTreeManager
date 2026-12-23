<?php

namespace Tests\Feature;

use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class LocationAddressTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create()->assignRole('Administrator'));
    }

    public function test_an_address_typed_by_hand_is_saved_and_stays_optional(): void
    {
        Livewire::test(CreateLocation::class)
            ->fillForm(['name' => 'Bank', 'address' => '1 Test Street', 'city' => 'Springfield', 'state' => 'ky', 'zip' => '41001'])
            ->call('create')
            ->assertHasNoFormErrors();
        Livewire::test(CreateLocation::class)
            ->fillForm(['name' => 'Mall'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('1 Test Street, Springfield, KY 41001', Location::query()->firstWhere('name', 'Bank')->full_address);
        $this->assertSame('', Location::query()->firstWhere('name', 'Mall')->full_address);
    }

    public function test_the_list_shows_and_searches_the_whole_address(): void
    {
        $bank = Location::factory()->create([
            'name' => 'Bank', 'address' => '1 Test Street', 'address_2' => 'Suite 4', 'city' => 'Springfield', 'state' => 'KY', 'zip' => '41001',
        ]);
        $mall = Location::factory()->create([
            'name' => 'Mall', 'address' => '2 Test Street', 'city' => 'Newport', 'state' => 'KY', 'zip' => '41002',
        ]);

        Livewire::test(ListLocations::class)
            ->assertSee('1 Test Street, Suite 4, Springfield, KY 41001')
            ->searchTable('test springfield')
            ->assertCanSeeTableRecords([$bank])
            ->assertCanNotSeeTableRecords([$mall]);
    }

    public function test_earlier_addresses_are_split_only_when_that_is_safe(): void
    {
        $migration = require database_path('migrations/2026_12_26_200000_split_location_address.php');
        $migration->down();

        $split = [
            '12 Oak St, Springfield, KY 41001' => ['12 Oak St', 'Springfield', 'KY', '41001'],
            '12 Oak St, Springfield ky 41001-1234' => ['12 Oak St', 'Springfield', 'KY', '41001-1234'],
            "12 Oak St\nFort Example, KY 41001" => ['12 Oak St', 'Fort Example', 'KY', '41001'],
            'Example Mall, 12 Oak St, Suite 4, Springfield, KY 41001' => ['Example Mall, 12 Oak St, Suite 4', 'Springfield', 'KY', '41001'],
        ];
        $keptWhole = [
            '12 Oak St',
            '12 Oak St, Springfield',
            '12 Oak St Springfield KY 41001',
            '12 Oak St, Suite B, KY 41001',
            '12 Oak St, Suite 4 Springfield KY 41001',
            'Example Mall, Oak St Springfield KY 41001',
            '12 Highway 8, Oak Rd 41001',
            '12 Oak St, Springfield, Kentucky 41001',
            '12 Oak St, Springfield, KY 41001, behind the bank',
        ];

        foreach ([...array_keys($split), ...$keptWhole] as $address) {
            DB::table('locations')->insert(['name' => $address, 'address' => $address]);
        }
        DB::table('locations')->insert(['name' => 'No address', 'address' => null]);

        $migration->up();

        foreach ($split as $address => $parts) {
            $location = Location::query()->firstWhere('name', $address);
            $this->assertSame($parts, [$location->address, $location->city, $location->state, $location->zip], $address);
        }
        foreach ($keptWhole as $address) {
            $location = Location::query()->firstWhere('name', $address);
            $this->assertSame([$address, null, null, null], [$location->address, $location->city, $location->state, $location->zip], $address);
        }
        $this->assertSame('', Location::query()->firstWhere('name', 'No address')->full_address);
    }
}
