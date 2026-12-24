<?php

namespace Tests\Feature;

use App\Filament\Resources\Households\HouseholdResource;
use App\Models\Child;
use App\Models\ForgottenAngel;
use App\Models\ForgottenAngelTag;
use App\Models\GiftCard;
use App\Models\GiftCardAmount;
use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\Location;
use App\Models\Note;
use App\Models\PaperForm;
use App\Models\PickupDay;
use App\Models\PrintRun;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\StreetAddress;
use App\Models\TagStep;
use App\Models\User;
use App\Models\WaitingRoomVideo;
use App\Models\Wish;
use App\Support\TagCounts;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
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
            Child::class, ForgottenAngel::class, ForgottenAngelTag::class, Household::class, GiftCard::class, GiftCardAmount::class, HouseholdMember::class, Location::class,
            Note::class, PaperForm::class, PickupDay::class, PrintRun::class, ProgramYear::class, StreetAddress::class,
            TagStep::class, User::class, WaitingRoomVideo::class, Wish::class,
        ];

        return array_combine(array_map(class_basename(...), $models), array_map(fn (string $model) => [$model], $models));
    }

    public function test_finished_households_get_their_own_pickup_times_and_tags(): void
    {
        $year = ProgramYear::factory()->has(PickupDay::factory())->create(['year' => now()->year + 1, 'households_per_appointment' => 1])->refresh();

        $households = Household::factory()->count(3)->finished()->for($year)->has(Child::factory()->count(2)->withWishes(), 'children')->create();

        $this->assertCount(3, $households->pluck('pickup_at')->filter()->unique());
        $this->assertSame([1, 2, 3], $households->pluck('number')->all());
        $this->assertSame(12, Wish::query()->readyForTags()->forYear($year)->count());
        $this->assertSame($households[0]->guardian_last_name, $households[0]->children->first()->last_name);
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
        $this->travelTo('2027-12-18 11:20');
        $this->seed(DemoSeeder::class);

        $year = ProgramYear::query()->sole();
        $finished = $year->households()->whereNotNull('completed_at');
        $this->assertTrue($year->is_current);
        $this->assertSame(500, $year->households()->count());
        $this->assertSame(2000, Child::query()->count());
        $this->assertCount(500, $year->households()->pluck('address')->map(fn (string $address) => Str::lower($address))->unique());
        $this->assertSame(495, $finished->clone()->whereNotNull('pickup_at')->count());
        $this->assertSame(0, $finished->clone()->outsidePickupHours($year)->count());
        $this->assertSame([500, 2000], [$year->last_household_number, $year->last_child_number]);
        $this->assertSame(10, Location::query()->count());

        // One guardian is on the household itself, the others are household members.
        $guardians = $finished->clone()->withCount('householdMembers')->get()->countBy(fn (Household $household) => $household->household_members_count + 1);
        $this->assertEqualsCanonicalizing([1, 2, 3, 4], $guardians->keys()->all());
        $this->assertSame($guardians->max(), $guardians[2]);

        $wishes = fn () => Wish::query()->forYear($year)->readyForTags();
        $this->assertEqualsWithDelta(0.9, $wishes()->has('printRuns')->count() / $wishes()->count(), 0.001);
        $this->assertEqualsWithDelta(0.9, $finished->clone()->has('printRuns')->count() / 495, 0.002);
        $this->assertGreaterThan(0, $wishes()->received()->count());
        $this->assertGreaterThan(0, $wishes()->notReturned()->count());
        $this->assertGreaterThan(0, $wishes()->needsReprint()->count());
        $this->assertGreaterThan(0, $wishes()->outdated()->count());
        $this->assertGreaterThan(0, $wishes()->substituted()->count());
        $this->assertGreaterThan(0, $wishes()->has('printRuns', '>=', 2)->count());

        // Four locations are finished, and the leftover tags of the first one moved.
        $this->assertSame(4, $year->locations()->wherePivotNotNull('finished_at')->count());
        $this->assertCount(5, TagCounts::giftTags($year)->filter(fn (TagCounts $counts) => $counts->notTaken > 0));
        $this->assertCount(3, TagCounts::forgottenAngelTags($year)->filter(fn (TagCounts $counts) => $counts->notTaken > 0));
        $this->assertSame(1, PrintRun::query()->whereNotNull('moved_from_id')->has('wishes')->count());

        $this->assertSame(5, ForgottenAngel::query()->forYear($year)->stillOut()->count());
        $this->assertSame(16, ForgottenAngelTag::query()->whereNotNull('received_at')->count());

        // One household at the gift card spot, and one up next.
        $this->assertSame([true, false], Household::query()->calledUp()->get()->map->isPickupIdChecked()->all());
        $this->assertSame(20, Household::query()->waiting()->count());
        $this->assertGreaterThan(0, Household::query()->waiting()->where('arrived_late', true)->count());
        $this->assertGreaterThan(100, GiftCard::query()->count());

        $pickedUp = $year->households()->whereNotNull('picked_up_at')->with('giftCard')->get();
        $this->assertSame(GiftCard::query()->count(), $pickedUp->count());

        foreach ($pickedUp as $household) {
            $this->assertGreaterThan(0, $household->giftCard->amount);
            $this->assertTrue(GiftCard::isLastFour($household->giftCard->last_four));
            $this->assertTrue(GiftCard::isSignature($household->giftCard->signature));
        }

        $this->actingAs(User::query()->where('username', 'staff')->sole())
            ->get(HouseholdResource::getUrl('view', ['record' => $pickedUp->first()]))
            ->assertSeeInOrder(['Last 4 digits', $pickedUp->first()->giftCard->last_four, 'Signature', $pickedUp->first()->giftCard->signature]);

        $this->assertSame(0, $year->households()->whereNotNull('picked_up_at')->whereNull('bag_ready_at')->count());

        $levels = User::query()->with('roles')->get()->mapWithKeys(fn (User $user) => [$user->username => $user->roles->sole()->name]);
        $this->assertEqualsCanonicalizing([
            'admin' => Role::ADMINISTRATOR,
            'staff' => 'Staff',
            'volunteer' => 'Volunteer',
            'warehouse' => 'Warehouse display',
            'waitingroom' => 'Waiting room display',
        ], $levels->all());

        foreach ($levels->keys() as $username) {
            $this->assertTrue(Auth::validate(['username' => $username, 'password' => $username]));
        }

        $this->assertGreaterThan(0, User::query()->where('username', 'admin')->sole()->unreadNotifications()->count());
    }

    /** Pickup has to be going on whenever the demo data is loaded, so the day can't run into the next one. */
    #[DataProvider('oddTimes')]
    public function test_the_demo_pickup_day_works_at_odd_times(string $time): void
    {
        $this->travelTo("2027-12-18 {$time}");
        $this->seed(DemoSeeder::class);

        $this->assertSame(495, Household::query()->whereNotNull('completed_at')->whereNotNull('pickup_at')->count());
        $this->assertSame(2, Household::query()->calledUp()->count());
        $this->assertGreaterThan(15, Household::query()->waiting()->count());
    }

    /** @return array<string, array{string}> */
    public static function oddTimes(): array
    {
        return ['just after midnight' => ['00:01'], 'just before midnight' => ['23:58']];
    }

    public function test_the_demo_data_is_never_added_to_a_site_that_is_in_use(): void
    {
        User::factory()->create();

        $this->artisan('db:seed', ['--class' => DemoSeeder::class])
            ->expectsOutputToContain('already has data')
            ->assertSuccessful();

        $this->assertSame(1, User::query()->count());
        $this->assertDatabaseEmpty('program_years');
        $this->assertDatabaseEmpty('households');
    }

    public function test_the_normal_seeder_adds_no_demo_data(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseEmpty('users');
        $this->assertDatabaseEmpty('program_years');
        $this->assertDatabaseEmpty('locations');
    }
}
