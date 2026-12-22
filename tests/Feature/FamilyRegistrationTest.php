<?php

namespace Tests\Feature;

use App\Filament\Resources\Families\Pages\CreateFamily;
use App\Filament\Resources\Families\Pages\EditFamily;
use App\Filament\Resources\Families\Pages\ListFamilies;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Filament\Resources\ProgramYears\Pages\EditProgramYear;
use App\Models\Child;
use App\Models\Family;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FamilyRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private ProgramYear $year;

    protected function setUp(): void
    {
        parent::setUp();

        Repeater::fake(); // Numbers the items 0, 1, 2 instead of with random keys.

        $this->travelTo('2027-11-05 10:00');
        $this->actingAs(User::factory()->create()->assignRole('Staff'));

        $this->year = ProgramYear::factory()->create(['year' => 2027, 'appointment_minutes' => 5, 'families_per_appointment' => 2]);
        $this->year->pickupDays()->create(['date' => '2027-12-18', 'opens_at' => '09:00', 'closes_at' => '09:10']);
        $this->year->makeCurrent();
    }

    /** @return array<string, mixed> */
    private function child(array $changes = []): array
    {
        return [
            'name' => 'Ana',
            'age' => 6,
            'gender' => 'girl',
            'shirt_size' => '6',
            'pants_size' => '6X',
            'shoe_size' => '12',
            'wishes' => [['description' => 'Art set'], ['description' => 'Soccer ball']],
            ...$changes,
        ];
    }

    /** @return array<string, mixed> */
    private function answers(array $changes = []): array
    {
        return [
            'guardian_name' => 'Maria Example',
            'address' => '1 Test Street',
            'phone' => '555-0100',
            'id_checked' => true,
            'children' => [$this->child()],
            ...$changes,
        ];
    }

    private function register(array $changes = []): Family
    {
        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers($changes))
            ->call('finish')
            ->assertHasNoFormErrors();

        return Family::query()->latest('id')->first();
    }

    public function test_a_finished_interview_is_numbered_and_given_a_pickup_time(): void
    {
        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers([
                'children' => [$this->child(), $this->child(['name' => 'Ben', 'gender' => 'boy'])],
                'householdMembers' => [['name' => 'Rosa', 'age' => 70, 'relationship' => 'Grandparent', 'phone' => '555-0101', 'email' => 'rosa@example.com', 'address' => null]],
            ]))
            ->call('finish')
            ->assertHasNoFormErrors()
            ->assertRedirect('/families/1/pickup');

        $family = Family::sole();
        $this->assertTrue($family->isComplete());
        $this->assertSame('27001', $family->full_number);
        $this->assertSame(['27001-0001', '27001-0002'], $family->children->map->full_number->all());
        $this->assertSame([1 => 'Art set', 2 => 'Soccer ball'], $family->children[1]->wishes->pluck('description', 'position')->all());
        $this->assertSame('555-0101', $family->householdMembers->sole()->phone);

        $this->get('/families/1/pickup')->assertOk()->assertSee('27001')->assertSee('Maria Example')->assertSee('Saturday, December 18 at 9:00 AM');
        $this->get('/families/1')->assertOk()->assertSee('27001-0002');
    }

    public function test_child_numbers_continue_from_one_family_to_the_next(): void
    {
        $this->register();
        $second = $this->register();

        $this->assertSame('27002-0002', $second->children->sole()->full_number);
    }

    public function test_pickup_times_fill_up_in_registration_order(): void
    {
        $times = collect(range(1, 4))->map(fn () => $this->register()->pickup_at->format('H:i'));

        $this->assertSame(['09:00', '09:00', '09:05', '09:05'], $times->all());

        // Every time is taken, so the fifth family is kept as unfinished.
        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['guardian_name' => 'Fifth']))
            ->call('finish')
            ->assertNotified('There are no open pickup times left')
            ->assertRedirect('/families');

        $fifth = Family::firstWhere('guardian_name', 'Fifth');
        $this->assertFalse($fifth->isComplete());
        $this->assertNull($fifth->pickup_at);

        // Once there are more pickup hours, it can be finished.
        $this->year->pickupDays()->create(['date' => '2027-12-19', 'opens_at' => '13:00', 'closes_at' => '14:00']);
        Livewire::test(EditFamily::class, ['record' => $fifth->id])->call('finish')->assertHasNoFormErrors();
        $this->assertSame('2027-12-19 13:00', $fifth->fresh()->pickup_at->format('Y-m-d H:i'));
    }

    public function test_pickup_times_that_have_passed_are_not_given_out(): void
    {
        $this->travelTo('2027-12-18 09:02');

        $this->assertSame('09:05', $this->register()->pickup_at->format('H:i'));
    }

    public function test_an_unfinished_interview_can_be_saved_and_finished_later(): void
    {
        Livewire::test(CreateFamily::class)
            ->fillForm(['guardian_name' => 'Maria Example', 'children' => [['name' => 'Ana']]])
            ->call('finish')
            ->assertHasFormErrors(['address', 'phone', 'id_checked', 'children.0.age', 'children.0.gender', 'children.0.shirt_size', 'children.0.wishes.0.description', 'children.0.wishes.1.description'])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect('/families');

        $family = Family::sole();
        $this->assertFalse($family->isComplete());
        $this->assertNull($family->pickup_at);
        $this->get("/families/{$family->id}/pickup")->assertNotFound();

        $childId = $family->children->sole()->id;
        $wishIds = $family->children->sole()->wishes->modelKeys();

        Livewire::test(EditFamily::class, ['record' => $family->id])
            ->call('finish')
            ->assertHasFormErrors(['address'])
            ->fillForm([
                'address' => '1 Test Street', 'phone' => '555-0100', 'id_checked' => true,
                'children' => ["record-{$childId}" => $this->child(['wishes' => [
                    "record-{$wishIds[0]}" => ['description' => 'Art set'],
                    "record-{$wishIds[1]}" => ['description' => 'Soccer ball'],
                ]])],
            ])
            ->call('finish')
            ->assertHasNoFormErrors()
            ->assertRedirect("/families/{$family->id}/pickup");

        $family->refresh();
        $this->assertTrue($family->isComplete());
        $this->assertSame($childId, $family->children->sole()->id);
        $this->assertSame(1, $family->children->sole()->number);
        $this->assertSame($wishIds, $family->children->sole()->wishes->modelKeys());
    }

    public function test_an_interview_can_be_saved_before_getting_to_the_children(): void
    {
        Livewire::test(CreateFamily::class)
            ->fillForm(['guardian_name' => 'Maria Example'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertCount(0, Family::sole()->children);
    }

    public function test_a_wish_is_at_most_three_words(): void
    {
        $page = Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['children' => [$this->child(['wishes' => [
                ['description' => 'Bicycle'], ['description' => ' Remote  control car '],
            ]])]]));

        // Leaving the field is enough to be told, and shortening it clears the message.
        $page->set('data.children.0.wishes.1.description', 'Big remote control car')
            ->assertHasFormErrors(['children.0.wishes.1.description'])
            ->assertHasNoFormErrors(['children.0.wishes.0.description'])
            ->call('create')
            ->assertHasFormErrors(['children.0.wishes.1.description'])
            ->set('data.children.0.wishes.1.description', 'Remote control car')
            ->assertHasNoFormErrors()
            ->call('finish')
            ->assertHasNoFormErrors();

        $this->assertSame(['Bicycle', 'Remote control car'], Family::sole()->children->sole()->wishes->pluck('description')->all());
    }

    public function test_finishing_needs_at_least_one_child(): void
    {
        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['children' => []]))
            ->call('finish')
            ->assertHasFormErrors(['children' => 'min']);
    }

    public function test_a_finished_registration_must_stay_complete_and_keeps_its_time(): void
    {
        $family = $this->register();

        Livewire::test(EditFamily::class, ['record' => $family->id])
            ->fillForm(['address' => null])
            ->call('save')
            ->assertHasFormErrors(['address'])
            ->fillForm(['address' => '2 New Street'])
            ->call('finish')
            ->assertHasNoFormErrors()
            ->assertRedirect("/families/{$family->id}");

        $this->assertSame('2 New Street', $family->fresh()->address);
        $this->assertEquals($family->pickup_at, $family->fresh()->pickup_at);
    }

    public function test_an_older_child_gives_a_warning_but_can_be_registered(): void
    {
        $this->year->update(['child_age_limit' => 10]);

        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['children' => [$this->child(['age' => 10])]]))
            ->assertDontSee('age limit of 10')
            ->fillForm($this->answers(['children' => [$this->child(['age' => 11])]]))
            ->assertSee('age limit of 10')
            ->call('finish')
            ->assertHasNoFormErrors();
    }

    public function test_a_returning_family_is_linked_without_copying_anything(): void
    {
        $old = $this->register(['children' => [$this->child(), $this->child(['name' => 'Ben'])]]);
        $stranger = $this->register();

        $this->travelTo('2028-11-05 10:00');
        $year = ProgramYear::factory()->create(['year' => 2028]);
        $year->pickupDays()->create(['date' => '2028-12-16', 'opens_at' => '09:00', 'closes_at' => '12:00']);
        $year->makeCurrent();

        $children = [$this->child(['age' => 7, 'previous_child_id' => $old->children[0]->id])];

        // A child from another family cannot be picked.
        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['previous_family_id' => $stranger->id]))
            ->fillForm(['children' => $children])
            ->call('finish')
            ->assertHasFormErrors(['children.0.previous_child_id']);

        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['previous_family_id' => $old->id]))
            ->fillForm(['children' => $children])
            ->call('finish')
            ->assertHasNoFormErrors();
        $new = Family::query()->latest('id')->first();

        $this->assertSame('28001-0001', $new->children->sole()->full_number);
        $this->assertTrue($new->previousFamily->is($old));
        $this->assertTrue($new->children->sole()->previousChild->is($old->children[0]));
        $this->assertSame(6, $old->children[0]->fresh()->age);

        // Removing the family link removes the child links as well.
        Livewire::test(EditFamily::class, ['record' => $new->id])
            ->set('data.previous_family_id', null)
            ->call('finish')
            ->assertHasNoFormErrors();
        $this->assertNull($new->fresh()->previous_family_id);
        $this->assertNull($new->children()->sole()->previous_child_id);

        // Last year's record is history now.
        $this->get("/families/{$old->id}")->assertOk();
        $this->get("/families/{$old->id}/edit")->assertForbidden();
    }

    public function test_only_earlier_years_can_be_linked(): void
    {
        $sameYear = $this->register();

        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['previous_family_id' => $sameYear->id]))
            ->call('finish')
            ->assertHasFormErrors(['previous_family_id']);
    }

    public function test_families_are_found_by_name_phone_child_or_number(): void
    {
        $ana = $this->register(['guardian_name' => 'Maria Example', 'phone' => '555-0111']);
        $ben = $this->register(['guardian_name' => 'Paul Sample', 'phone' => '555-0122', 'children' => [$this->child(['name' => 'Ben'])]]);

        foreach (['paul', '0122', 'ben', '27002', '27002-0002'] as $search) {
            Livewire::test(ListFamilies::class)
                ->searchTable($search)
                ->assertCanSeeTableRecords([$ben])
                ->assertCanNotSeeTableRecords([$ana]);
        }
    }

    public function test_the_list_shows_the_current_year(): void
    {
        $old = Family::factory()->for(ProgramYear::factory()->create(['year' => 2026]))->create();
        $new = $this->register();

        Livewire::test(ListFamilies::class)
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$old])
            ->filterTable('program_year_id', $old->program_year_id)
            ->assertCanSeeTableRecords([$old]);
    }

    public function test_changed_pickup_hours_can_be_followed_up(): void
    {
        $moved = $this->register();
        $this->year->pickupDays()->update(['date' => '2027-12-19']);
        $fine = $this->register();

        Livewire::test(ListFamilies::class)
            ->filterTable('needs_new_pickup_time')
            ->assertCanSeeTableRecords([$moved])
            ->assertCanNotSeeTableRecords([$fine]);

        Livewire::test(ViewFamily::class, ['record' => $fine->id])->assertActionHidden('newPickupTime');
        Livewire::test(ViewFamily::class, ['record' => $moved->id])->callAction('newPickupTime');

        $this->assertSame('2027-12-19 09:00', $moved->fresh()->pickup_at->format('Y-m-d H:i'));
    }

    public function test_only_an_unfinished_interview_can_be_deleted_and_its_numbers_are_not_reused(): void
    {
        $finished = $this->register();
        $this->assertFalse(auth()->user()->can('delete', $finished));

        Livewire::test(CreateFamily::class)
            ->fillForm(['guardian_name' => 'Mistake', 'children' => [['name' => 'X']]])
            ->call('create');
        Livewire::test(EditFamily::class, ['record' => Family::firstWhere('guardian_name', 'Mistake')->id])->callAction('delete');

        $this->assertSame(1, Child::count());
        $this->assertSame('27003-0003', $this->register()->children->sole()->full_number);
    }

    public function test_the_year_cannot_change_once_families_have_numbers(): void
    {
        $this->register();
        $this->actingAs(User::factory()->create()->assignRole(Role::ADMINISTRATOR));

        Livewire::test(EditProgramYear::class, ['record' => $this->year->id])->assertFormFieldDisabled('year');
    }

    public function test_only_people_with_permission_see_families(): void
    {
        $family = $this->register();
        $urls = ['/families', '/families/create', '/families/blank-form', "/families/{$family->id}", "/families/{$family->id}/edit", "/families/{$family->id}/pickup"];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get('/families/blank-form')->assertRedirect('/login');
    }

    public function test_an_id_can_be_scanned_while_interviewing_but_the_photo_is_not_a_form_field(): void
    {
        $family = $this->register();

        foreach (['/families/create', "/families/{$family->id}/edit"] as $url) {
            $input = str($this->get($url)->assertOk()->getContent())->match('/<input type="file"[^>]*>/')->toString();

            $this->assertNotSame('', $input);
            $this->assertStringNotContainsString('name=', $input);
            $this->assertStringNotContainsString('wire:', $input);
        }

        $this->get("/families/{$family->id}")->assertOk()->assertDontSee('type="file"', escape: false);
    }

    public function test_there_is_no_registration_without_a_current_year(): void
    {
        $this->year->forceFill(['is_current' => false])->save();

        $this->get('/families')->assertOk();
        $this->get('/families/create')->assertForbidden();
    }
}
