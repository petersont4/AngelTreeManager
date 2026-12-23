<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\Family;
use App\Models\HouseholdMember;
use App\Models\Location;
use App\Models\Note;
use App\Models\PaperForm;
use App\Models\PickupDay;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\TagStep;
use App\Models\User;
use App\Models\Wish;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FactoriesAndSeedersTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    /** @param  class-string<Model>  $model */
    #[DataProvider('models')]
    public function test_every_factory_can_create_a_record_by_itself(string $model): void
    {
        $this->assertModelExists($model::factory()->create());
    }

    /** @return array<string, array{class-string<Model>}> */
    public static function models(): array
    {
        $models = [
            Child::class, Family::class, HouseholdMember::class, Location::class, Note::class, PaperForm::class,
            PickupDay::class, PrintRun::class, ProgramYear::class, TagStep::class, User::class, Wish::class,
        ];

        return array_combine(array_map(class_basename(...), $models), array_map(fn (string $model) => [$model], $models));
    }

    public function test_finished_families_get_their_own_pickup_times_and_tags(): void
    {
        $year = ProgramYear::factory()->has(PickupDay::factory())->create(['year' => now()->year + 1, 'families_per_appointment' => 1])->refresh();

        $families = Family::factory()->count(3)->finished()->for($year)->has(Child::factory()->count(2)->withWishes(), 'children')->create();

        $this->assertCount(3, $families->pluck('pickup_at')->filter()->unique());
        $this->assertSame([1, 2, 3], $families->pluck('number')->all());
        $this->assertSame(12, Wish::query()->readyForTags()->forYear($year)->count());
        $this->assertSame($families[0]->guardian_last_name, $families[0]->children->first()->last_name);
    }

    public function test_a_scanned_tag_was_printed(): void
    {
        $received = TagStep::factory()->create();
        $reprint = TagStep::factory()->needsReprint()->create();

        $this->assertTrue($received->is($received->wish->receivedStep()));
        $this->assertTrue($reprint->is($reprint->wish->needsReprintStep()));
    }

    public function test_the_demo_data_has_something_for_every_screen(): void
    {
        $this->seed(DemoSeeder::class);

        $year = ProgramYear::current();
        $this->assertSame(now()->year, $year->year);
        $this->assertSame(2, ProgramYear::query()->count());
        $this->assertSame(60, $year->families()->whereNotNull('completed_at')->count());
        $this->assertSame(4, $year->families()->whereNull('completed_at')->count());
        $this->assertSame(0, $year->families()->whereNotNull('completed_at')->whereNull('pickup_at')->count());
        $this->assertSame(15, $year->families()->withoutBagTag()->count());
        $this->assertTrue(User::query()->where('email', 'admin@example.com')->sole()->hasRole(Role::ADMINISTRATOR));

        $wishes = fn () => Wish::query()->forYear($year);
        $this->assertGreaterThan(0, $wishes()->received()->count());
        $this->assertGreaterThan(0, $wishes()->needsReprint()->count());
        $this->assertGreaterThan(0, $wishes()->has('printRuns', '>=', 2)->count());
        $this->assertGreaterThan(0, $wishes()->readyForTags()->pending()->count());
        $this->assertGreaterThan(0, $wishes()->substituted()->count());
        $this->assertSame(9, $year->families()->whereNotNull('bag_ready_at')->count());
        $this->assertGreaterThan(0, PrintRun::query()->whereNotNull('cancelled_at')->count());
        $this->assertSame(10, PaperForm::query()->whereNull('family_id')->count());
    }

    public function test_the_demo_data_is_never_added_to_a_site_that_is_in_use(): void
    {
        User::factory()->create();

        $this->artisan('db:seed', ['--class' => DemoSeeder::class])
            ->expectsOutputToContain('already has data')
            ->assertSuccessful();

        $this->assertSame(1, User::query()->count());
        $this->assertDatabaseEmpty('program_years');
        $this->assertDatabaseEmpty('families');
    }

    public function test_the_normal_seeder_adds_no_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('program_years');
        $this->assertDatabaseEmpty('locations');
    }
}
