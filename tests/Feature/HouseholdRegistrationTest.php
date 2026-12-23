<?php

namespace Tests\Feature;

use App\Enums\NoteType;
use App\Filament\Resources\Households\Pages\CreateHousehold;
use App\Filament\Resources\Households\Pages\EditHousehold;
use App\Filament\Resources\Households\Pages\ListHouseholds;
use App\Filament\Resources\Households\Pages\ViewHousehold;
use App\Filament\Resources\ProgramYears\Pages\EditProgramYear;
use App\Models\Child;
use App\Models\Household;
use App\Models\PaperForm;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use App\Support\Barcode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class HouseholdRegistrationTest extends TestCase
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

        $this->year = ProgramYear::factory()->create(['year' => 2027, 'appointment_minutes' => 5, 'households_per_appointment' => 2]);
        $this->year->pickupDays()->create(['date' => '2027-12-18', 'opens_at' => '09:00', 'closes_at' => '09:10']);
        $this->year->makeCurrent();
    }

    /** @return array<string, mixed> */
    private function child(array $changes = []): array
    {
        return [
            'first_name' => 'Ana',
            'last_name' => 'Example',
            'birthday' => '2021-05-01',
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
            'guardian_first_name' => 'Maria',
            'guardian_last_name' => 'Example',
            'guardian_relationship' => 'Mother',
            'guardian_birthday' => '1990-02-03',
            'address' => '1 Test Street',
            'city' => 'Springfield',
            'state' => 'il',
            'zip' => '62701',
            'phone' => '(555)555-0100',
            'id_checked' => true,
            'children' => [$this->child()],
            ...$changes,
        ];
    }

    private function register(array $changes = []): Household
    {
        Livewire::test(CreateHousehold::class)
            ->fillForm($this->answers($changes))
            ->call('finish')
            ->assertHasNoFormErrors();

        return Household::query()->latest('id')->first();
    }

    public function test_a_finished_interview_is_numbered_and_given_a_pickup_time(): void
    {
        $page = Livewire::test(CreateHousehold::class)
            ->fillForm($this->answers([
                'children' => [$this->child(), $this->child(['first_name' => 'Ben', 'gender' => 'boy'])],
                'householdMembers' => [['first_name' => 'Rosa', 'last_name' => 'Sample', 'birthday' => '1957-03-02', 'relationship' => 'Grandparent', 'phone' => '555 555 0101', 'email' => 'rosa@example.com']],
            ]))
            ->call('finish')
            ->assertHasNoFormErrors();

        $household = Household::sole();
        $page->assertRedirect("/households/{$household->id}?registered=1");
        $this->assertTrue($household->isComplete());
        $this->assertSame('27001', $household->full_number);
        $this->assertSame('Mother', $household->guardian_relationship);
        $this->assertSame('1990-02-03', $household->guardian_birthday->toDateString());
        $this->assertSame('1 Test Street, Springfield, IL 62701', $household->full_address);
        $this->assertSame(['27001-0001', '27001-0002'], $household->children->map->full_number->all());
        $this->assertSame([1 => 'Art set', 2 => 'Soccer ball'], $household->children[1]->wishes->pluck('description', 'position')->all());
        $this->assertSame('(555)555-0101', $household->householdMembers->sole()->phone);

        $this->get("/households/{$household->id}?registered=1")->assertOk()
            ->assertSee('Household 27001 is registered')->assertSee('Maria Example')->assertSee('Saturday, December 18 at 9:00 AM')
            ->assertSee('Register another household')->assertSee('27001-0002');
        $this->get("/households/{$household->id}")->assertOk()
            ->assertSee('View Household 27001')->assertSee('Saturday, December 18 at 9:00 AM')
            ->assertDontSee('Register another household');
        $this->get("/families/{$household->id}/pickup")->assertRedirect("/households/{$household->id}");
    }

    public function test_child_numbers_continue_from_one_household_to_the_next(): void
    {
        $this->register();
        $second = $this->register();

        $this->assertSame('27002-0002', $second->children->sole()->full_number);
    }

    public function test_pickup_times_fill_up_in_registration_order(): void
    {
        $times = collect(range(1, 4))->map(fn () => $this->register()->pickup_at->format('H:i'));

        $this->assertSame(['09:00', '09:00', '09:05', '09:05'], $times->all());

        // Every time is taken, so the fifth household is kept as unfinished.
        Livewire::test(CreateHousehold::class)
            ->fillForm($this->answers(['guardian_first_name' => 'Fifth']))
            ->call('finish')
            ->assertNotified('There are no open pickup times left')
            ->assertRedirect('/households');

        $fifth = Household::firstWhere('guardian_first_name', 'Fifth');
        $this->assertFalse($fifth->isComplete());
        $this->assertNull($fifth->pickup_at);

        // Once there are more pickup hours, it can be finished.
        $this->year->pickupDays()->create(['date' => '2027-12-19', 'opens_at' => '13:00', 'closes_at' => '14:00']);
        Livewire::test(EditHousehold::class, ['record' => $fifth->id])->call('finish')->assertHasNoFormErrors();
        $this->assertSame('2027-12-19 13:00', $fifth->fresh()->pickup_at->format('Y-m-d H:i'));
    }

    public function test_pickup_times_that_have_passed_are_not_given_out(): void
    {
        $this->travelTo('2027-12-18 09:02');

        $this->assertSame('09:05', $this->register()->pickup_at->format('H:i'));
    }

    public function test_an_unfinished_interview_can_be_saved_and_finished_later(): void
    {
        Livewire::test(CreateHousehold::class)
            ->fillForm(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example', 'children' => [['first_name' => 'Ana']]])
            ->call('finish')
            ->assertHasFormErrors(['guardian_relationship', 'address', 'city', 'state', 'zip', 'phone', 'id_checked', 'children.0.birthday', 'children.0.gender', 'children.0.shirt_size', 'children.0.wishes.0.description', 'children.0.wishes.1.description'])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect('/households');

        $household = Household::sole();
        $this->assertFalse($household->isComplete());
        $this->assertNull($household->pickup_at);
        $this->get("/households/{$household->id}")->assertOk()->assertSee('Not finished')->assertDontSee('Pickup details')->assertDontSee('Scan the appointment card');
        Livewire::test(ViewHousehold::class, ['record' => $household->id])->call('addPaperForm', 'APMT-0000-0000')->assertForbidden();

        $childId = $household->children->sole()->id;
        $wishIds = $household->children->sole()->wishes->modelKeys();

        Livewire::test(EditHousehold::class, ['record' => $household->id])
            ->call('finish')
            ->assertHasFormErrors(['address'])
            ->fillForm([
                'guardian_relationship' => 'Mother', 'address' => '1 Test Street', 'city' => 'Springfield', 'state' => 'IL', 'zip' => '62701', 'phone' => '(555)555-0100', 'id_checked' => true,
                'children' => ["record-{$childId}" => $this->child(['wishes' => [
                    "record-{$wishIds[0]}" => ['description' => 'Art set'],
                    "record-{$wishIds[1]}" => ['description' => 'Soccer ball'],
                ]])],
            ])
            ->call('finish')
            ->assertHasNoFormErrors()
            ->assertRedirect("/households/{$household->id}?registered=1");

        $household->refresh();
        $this->assertTrue($household->isComplete());
        $this->assertSame($childId, $household->children->sole()->id);
        $this->assertSame(1, $household->children->sole()->number);
        $this->assertSame($wishIds, $household->children->sole()->wishes->modelKeys());
    }

    public function test_an_interview_can_be_saved_before_getting_to_the_children(): void
    {
        Livewire::test(CreateHousehold::class)
            ->fillForm(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertCount(0, Household::sole()->children);
    }

    public function test_a_wish_is_at_most_three_words(): void
    {
        $page = Livewire::test(CreateHousehold::class)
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

        $this->assertSame(['Bicycle', 'Remote control car'], Household::sole()->children->sole()->wishes->pluck('description')->all());
    }

    public function test_the_form_has_one_registration_note_for_the_household_and_for_each_child(): void
    {
        $household = $this->register([
            'registrationNote' => ['body' => 'Speaks Spanish'],
            'children' => [
                $this->child(['registrationNote' => ['body' => 'Allergic to wool']]),
                $this->child(['first_name' => 'Ben']),
            ],
        ]);
        $author = auth()->user();
        [$ana, $ben] = $household->children;

        $this->assertSame(NoteType::Registration, $household->notes->sole()->type);
        $this->assertSame('Speaks Spanish', $household->notes->sole()->body);
        $this->assertSame(NoteType::Registration, $ana->notes->sole()->type);
        $this->assertTrue($ana->notes->sole()->user->is($author));
        $this->assertCount(0, $ben->notes);

        // Another kind of note, as later parts of the program will add, is left alone by the form.
        DB::table('notes')->insert(['child_id' => $ana->id, 'type' => 'other', 'body' => 'Something else']);

        Livewire::test(EditHousehold::class, ['record' => $household->id])
            ->assertFormSet(['registrationNote.body' => 'Speaks Spanish'])
            ->set('data.registrationNote.body', '')
            ->set("data.children.record-{$ana->id}.registrationNote.body", 'Allergic to wool and nuts')
            ->call('finish')
            ->assertHasNoFormErrors();

        $this->assertNull($household->fresh()->registrationNote);
        $this->assertSame(['Allergic to wool and nuts', 'Something else'], $ana->notes()->pluck('body')->all());
    }

    public function test_blank_forms_are_printed_with_a_different_barcode_each(): void
    {
        Livewire::test(ListHouseholds::class)->assertActionVisible('blankForms');
        $this->post('/households/blank-forms', ['count' => 0])->assertSessionHasErrors('count');
        $page = $this->post('/households/blank-forms', ['count' => 3]);

        $forms = PaperForm::all();
        $page->assertRedirect('/households/blank-forms/'.$forms[0]->batch);
        $this->assertCount(3, $forms->pluck('code')->unique());

        $page = $this->get('/households/blank-forms/'.$forms[0]->batch)->assertOk();
        $forms->each(fn (PaperForm $form) => $page->assertSee(Barcode::readable($form->code)));
        $this->assertSame(3, substr_count($page->getContent(), '<svg'));
        $this->get('/households/blank-forms/unknown')->assertNotFound();
    }

    public function test_staff_link_a_paper_form_to_the_household_by_its_barcode(): void
    {
        PaperForm::createBatch(2);
        [$form, $spare] = PaperForm::all();
        $household = $this->register();
        $other = $this->register();
        $noForm = fn () => Livewire::test(ListHouseholds::class)->filterTable('no_paper_form');
        $noForm()->assertCanSeeTableRecords([$household, $other])->assertTableActionVisible('scanCard', $household);
        Livewire::test(ListHouseholds::class)->assertActionHasUrl(TestAction::make('scanCard')->table($household), url("/households/{$household->id}?scan=1"));
        $this->get("/households/{$household->id}?scan=1")->assertSee('$nextTick(() => start())', false);
        $this->get("/households/{$household->id}")->assertSee('Scan the appointment card')->assertDontSee('$nextTick(() => start())', false);

        Livewire::test(ViewHousehold::class, ['record' => $household->id])
            ->call('addPaperForm', 'APMT-0000-0000')
            ->assertNotified('That is not one of the printed cards')
            // Typed by hand, so the case and dashes do not matter.
            ->call('addPaperForm', Str::lower(Barcode::readable($form->code)))
            ->assertRedirect("/households/{$household->id}");
        $this->assertTrue($household->paperForms->sole()->is($form));
        Livewire::test(ListHouseholds::class)->assertActionHidden(TestAction::make('scanCard')->table($household));

        Livewire::test(ViewHousehold::class, ['record' => $other->id])
            ->call('addPaperForm', $form->code)
            ->assertNotified('That card belongs to another household');
        $this->assertCount(0, $other->fresh()->paperForms);

        $noForm()->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$household]);
        Livewire::test(ListHouseholds::class)->searchTable($form->code)
            ->assertCanSeeTableRecords([$household])->assertCanNotSeeTableRecords([$other]);

        // A household can have several, and any of them finds it.
        Livewire::test(ViewHousehold::class, ['record' => $household->id])
            ->assertDontSee('Scan the appointment card')
            ->callAction(TestAction::make('addAnotherCard')->schemaComponent(schema: 'content'))
            ->assertSee('Scan the appointment card')
            ->call('addPaperForm', $spare->code);
        $this->assertSame([$form->id, $spare->id], $household->fresh()->paperForms->modelKeys());
        $this->assertSame([$household->id], Household::query()->search($form->code)->pluck('id')->all());
        $this->assertSame([$household->id], Household::query()->search($spare->code)->pluck('id')->all());

        // A lost one can be removed, and no longer finds the household.
        Livewire::test(ViewHousehold::class, ['record' => $household->id])
            ->callAction(TestAction::make("removeCard{$form->id}")->schemaComponent("card{$form->id}", schema: 'content'))
            ->assertNotified('Appointment card removed')
            ->assertRedirect("/households/{$household->id}");
        $this->assertTrue($household->fresh()->paperForms->sole()->is($spare));
        $this->assertSame(0, Household::query()->search($form->code)->count());

        // Right after the interview, the page stays the one that offers to register the next household.
        $third = $this->register();
        PaperForm::createBatch(1);
        Livewire::withQueryParams(['registered' => 1])->test(ViewHousehold::class, ['record' => $third->id])
            ->call('addPaperForm', PaperForm::latest('id')->first()->code)
            ->assertRedirect("/households/{$third->id}?registered=1");
    }

    public function test_the_guardians_last_name_is_filled_in_for_everyone_else(): void
    {
        $page = Livewire::test(CreateHousehold::class);
        $child = array_key_first($page->get('data.children'));

        $page->set('data.guardian_last_name', 'Exmaple')
            ->assertSet("data.children.{$child}.last_name", 'Exmaple')
            // Correcting a typo corrects it everywhere.
            ->set('data.guardian_last_name', 'Example')
            ->assertSet("data.children.{$child}.last_name", 'Example')
            ->callAction(TestAction::make('add')->schemaComponent('children'))
            ->callAction(TestAction::make('add')->schemaComponent('householdMembers'));
        $member = array_key_first($page->get('data.householdMembers'));
        $second = array_key_last($page->get('data.children'));

        $page->assertSet("data.children.{$second}.last_name", 'Example')
            ->assertSet("data.householdMembers.{$member}.last_name", 'Example')
            // A name that staff changed is left alone.
            ->set("data.children.{$second}.last_name", 'Sample')
            ->set('data.guardian_last_name', 'Other')
            ->assertSet("data.children.{$child}.last_name", 'Other')
            ->assertSet("data.children.{$second}.last_name", 'Sample')
            ->assertSet("data.householdMembers.{$member}.last_name", 'Other');

        // A child with nothing but the filled-in name does not count as entered.
        Livewire::test(CreateHousehold::class)
            ->set('data.guardian_first_name', 'Maria')
            ->set('data.guardian_last_name', 'Example')
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(0, Household::sole()->children()->count());

        // Later, a new name for the guardian does not rename children already saved.
        $household = $this->register();
        $page = Livewire::test(EditHousehold::class, ['record' => $household->id])->set('data.guardian_last_name', 'New');
        $this->assertSame(['Example'], array_values(array_column($page->get('data.children'), 'last_name')));
    }

    public function test_changing_a_finished_household_adds_a_note_of_what_changed(): void
    {
        $household = $this->register();
        $this->assertCount(0, $household->changeNotes);
        $child = $household->children->sole();

        Livewire::test(EditHousehold::class, ['record' => $household->id])
            ->set('data.phone', '(555)555-0199')
            ->set('data.email', 'maria@example.com')
            ->set("data.children.record-{$child->id}.shirt_size", '8')
            ->set("data.children.record-{$child->id}.wishes.record-{$child->wishes[0]->id}.description", 'Red bicycle')
            ->call('finish')
            ->assertHasNoFormErrors();

        $note = $household->changeNotes()->sole();
        $this->assertSame(auth()->id(), $note->user_id);
        $this->assertSame([
            'Phone number: "(555)555-0100" changed to "(555)555-0199"',
            'Email address: added "maria@example.com"',
            'Child Ana Example, shirt size: "6" changed to "8"',
            'Child Ana Example, first wish: "Art set" changed to "Red bicycle"',
        ], explode("\n", $note->body));
        $this->get("/households/{$household->id}")->assertSee('Phone number: "(555)555-0100" changed to "(555)555-0199"')->assertSee('by '.auth()->user()->name);

        // Saving without changing anything, or with a mistake, adds nothing.
        Livewire::test(EditHousehold::class, ['record' => $household->id])->call('finish')->assertHasNoFormErrors();
        Livewire::test(EditHousehold::class, ['record' => $household->id])->set('data.phone', '')->call('finish')->assertHasFormErrors(['phone']);

        Livewire::test(EditHousehold::class, ['record' => $household->id])->set('data.phone', '555-0100')->call('finish')->assertHasFormErrors(['phone']);
        $this->assertSame(1, $household->changeNotes()->count());

        // Children who come and go, and cards.
        Livewire::test(EditHousehold::class, ['record' => $household->id])
            ->set('data.children', [$this->child(['first_name' => 'Ben'])])
            ->call('finish')
            ->assertHasNoFormErrors();
        $this->assertSame("Child Ana Example: removed\nChild Ben Example: added", $household->changeNotes()->first()->body);

        PaperForm::createBatch(1);
        Livewire::test(ViewHousehold::class, ['record' => $household->id])->call('addPaperForm', PaperForm::sole()->code);
        $this->assertStringStartsWith('APMT-', Barcode::readable(PaperForm::sole()->code));
        $this->assertSame('Appointment card '.Barcode::readable(PaperForm::sole()->code).': added', $household->changeNotes()->first()->body);
    }

    public function test_an_unfinished_interview_gets_no_notes_of_changes(): void
    {
        Livewire::test(CreateHousehold::class)
            ->fillForm(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example', 'children' => []])
            ->call('create');

        Livewire::test(EditHousehold::class, ['record' => Household::sole()->id])
            ->fillForm($this->answers())
            ->call('finish')
            ->assertHasNoFormErrors();

        $this->assertTrue(Household::sole()->isComplete());
        $this->assertCount(0, Household::sole()->changeNotes);
    }

    public function test_an_address_already_registered_this_year_gives_a_warning(): void
    {
        $old = Household::factory()->for(ProgramYear::factory()->create(['year' => 2026]))->create(['address' => '12 Oak Street', 'zip' => '62701']);
        $first = $this->register(['address' => '12 Oak Street']);

        Livewire::test(CreateHousehold::class)
            ->fillForm($this->answers(['address' => '14 Oak Street']))
            ->assertDontSee('already registered')
            ->fillForm(['address' => '12 oak st.'])
            ->assertSee('already registered')
            // The name links to that household. Its number is left out.
            ->assertSee("/households/{$first->id}\"", escape: false)
            ->assertDontSee($first->full_number)
            ->assertDontSee("/households/{$old->id}\"", escape: false)
            // The same street in another town is a different address.
            ->fillForm(['zip' => '10001'])
            ->assertDontSee('already registered')
            ->fillForm(['zip' => '62701-1234'])
            ->assertSee('already registered')
            // Only a warning: it can still be finished.
            ->call('finish')
            ->assertHasNoFormErrors();

        $this->get("/households/{$first->id}/edit")->assertSee('already registered');
        $this->get("/households/{$old->id}")->assertDontSee('already registered');
    }

    public function test_finishing_needs_at_least_one_child(): void
    {
        Livewire::test(CreateHousehold::class)
            ->fillForm($this->answers(['children' => []]))
            ->call('finish')
            ->assertHasFormErrors(['children' => 'min']);
    }

    public function test_a_finished_registration_must_stay_complete_and_keeps_its_time(): void
    {
        $household = $this->register();

        Livewire::test(EditHousehold::class, ['record' => $household->id])
            ->fillForm(['address' => null])
            ->call('save')
            ->assertHasFormErrors(['address'])
            ->fillForm(['address' => '2 New Street'])
            ->call('finish')
            ->assertHasNoFormErrors()
            ->assertRedirect("/households/{$household->id}");

        $this->assertSame('2 New Street', $household->fresh()->address);
        $this->assertEquals($household->pickup_at, $household->fresh()->pickup_at);
    }

    public function test_a_birthday_has_to_be_possible_and_gives_the_age(): void
    {
        foreach (['2027-11-06', '0201-05-01'] as $birthday) {
            Livewire::test(CreateHousehold::class)
                ->fillForm($this->answers(['children' => [$this->child(['birthday' => $birthday])]]))
                ->call('finish')
                ->assertHasFormErrors(['children.0.birthday']);
        }

        $this->assertSame(0, $this->register(['children' => [$this->child(['birthday' => '2027-11-05'])]])->children->sole()->age);
    }

    public function test_the_guardians_birthday_is_optional(): void
    {
        $household = $this->register(['guardian_birthday' => null]);

        $this->assertTrue($household->isComplete());
        $this->assertNull($household->guardian_birthday);
    }

    public function test_an_older_child_gives_a_warning_but_can_be_registered(): void
    {
        $this->year->update(['child_age_limit' => 10]);

        Livewire::test(CreateHousehold::class)
            ->fillForm($this->answers(['children' => [$this->child(['birthday' => '2016-11-06'])]]))
            ->assertSee('10 years old')->assertDontSee('age limit of 10')
            ->fillForm($this->answers(['children' => [$this->child(['birthday' => '2016-11-05'])]]))
            ->assertSee('11 years old, over the age limit of 10')
            ->call('finish')
            ->assertHasNoFormErrors();
    }

    private function startYear2028(): void
    {
        $this->travelTo('2028-11-05 10:00');
        $year = ProgramYear::factory()->create(['year' => 2028]);
        $year->pickupDays()->create(['date' => '2028-12-16', 'opens_at' => '09:00', 'closes_at' => '12:00']);
        $year->makeCurrent();
    }

    public function test_a_record_keeps_the_age_a_child_had_that_year(): void
    {
        $old = $this->register()->children->sole();
        $this->startYear2028();
        $new = $this->register()->children->sole();

        $this->assertSame([6, 7], [$old->fresh()->age, $new->age]);
    }

    public function test_households_are_found_by_name_phone_child_or_number(): void
    {
        $ana = $this->register(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example', 'phone' => '(555)555-0111']);
        $ben = $this->register(['guardian_first_name' => 'Paul', 'guardian_last_name' => 'Sample', 'phone' => '(555)555-0122', 'children' => [$this->child(['first_name' => 'Ben'])]]);

        foreach (['paul', 'paul sam', 'ben exa', '0122', '555-555-0122', '5555550122', 'ben', '27002', '27002-0002'] as $search) {
            Livewire::test(ListHouseholds::class)
                ->searchTable($search)
                ->assertCanSeeTableRecords([$ben])
                ->assertCanNotSeeTableRecords([$ana]);
        }
    }

    public function test_the_list_shows_the_current_year(): void
    {
        $old = Household::factory()->for(ProgramYear::factory()->create(['year' => 2026]))->create();
        $new = $this->register();

        Livewire::test(ListHouseholds::class)
            ->assertCanSeeTableRecords([$new])
            ->assertCanNotSeeTableRecords([$old])
            ->filterTable('program_year_id', $old->program_year_id)
            ->assertCanSeeTableRecords([$old]);
    }

    public function test_long_names_wrap_so_they_do_not_push_other_columns_off_the_screen(): void
    {
        foreach (['guardian_name', 'children.name', 'pickup_at'] as $column) {
            Livewire::test(ListHouseholds::class)->assertTableColumnExists($column, fn (TextColumn $column) => $column->canWrap());
        }
    }

    public function test_clicking_a_row_opens_the_view_page(): void
    {
        $household = $this->register();

        $table = Livewire::test(ListHouseholds::class)
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionVisible('edit', $household)
            ->instance()->getTable();

        $this->assertSame("/households/{$household->id}", parse_url($table->getRecordUrl($household), PHP_URL_PATH));
    }

    public function test_changed_pickup_hours_can_be_followed_up(): void
    {
        $moved = $this->register();
        $this->year->pickupDays()->update(['date' => '2027-12-19']);
        $fine = $this->register();

        Livewire::test(ListHouseholds::class)
            ->filterTable('needs_new_pickup_time')
            ->assertCanSeeTableRecords([$moved])
            ->assertCanNotSeeTableRecords([$fine]);

        Livewire::test(ViewHousehold::class, ['record' => $fine->id])->assertActionHidden('newPickupTime');
        Livewire::test(ViewHousehold::class, ['record' => $moved->id])->callAction('newPickupTime')
            ->assertNotified('New pickup time: Sunday, December 19 at 9:00 AM')
            ->assertRedirect("/households/{$moved->id}");

        $this->assertSame('2027-12-19 09:00', $moved->fresh()->pickup_at->format('Y-m-d H:i'));
    }

    public function test_only_an_unfinished_interview_can_be_deleted_and_its_numbers_are_not_reused(): void
    {
        $finished = $this->register();
        $this->assertFalse(auth()->user()->can('delete', $finished));

        Livewire::test(CreateHousehold::class)
            ->fillForm(['guardian_first_name' => 'Test', 'guardian_last_name' => 'Mistake', 'children' => [['first_name' => 'X']]])
            ->call('create');
        Livewire::test(EditHousehold::class, ['record' => Household::firstWhere('guardian_last_name', 'Mistake')->id])->callAction('delete');

        $this->assertSame(1, Child::count());
        $this->assertSame('27003-0003', $this->register()->children->sole()->full_number);
    }

    public function test_the_year_cannot_change_once_households_have_numbers(): void
    {
        $this->register();
        $this->actingAs(User::factory()->create()->assignRole(Role::ADMINISTRATOR));

        Livewire::test(EditProgramYear::class, ['record' => $this->year->id])->assertFormFieldDisabled('year');
    }

    public function test_only_people_with_permission_see_households(): void
    {
        $household = $this->register();
        $urls = ['/households', '/households/create', '/households/blank-forms/'.PaperForm::createBatch(1), "/households/{$household->id}", "/households/{$household->id}/edit"];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get('/households/blank-forms/x')->assertRedirect('/login');
    }

    public function test_an_id_can_be_scanned_while_interviewing_but_the_photo_is_not_a_form_field(): void
    {
        $household = $this->register();

        // Every page has one for the scan button at the top. The pages with a form also have one for the ID, and a household without an appointment card has one for that.
        foreach (['/households/create' => 2, "/households/{$household->id}/edit" => 2, "/households/{$household->id}" => 2] as $url => $count) {
            $inputs = str($this->get($url)->assertOk()->getContent())->matchAll('/<input type="file"[^>]*>/');

            $this->assertCount($count, $inputs);
            $this->assertStringNotContainsString('name=', $inputs->join(''));
            $this->assertStringNotContainsString('wire:', $inputs->join(''));
        }
    }

    public function test_there_is_no_registration_without_a_current_year(): void
    {
        $this->year->forceFill(['is_current' => false])->save();

        $this->get('/households')->assertOk();
        $this->get('/households/create')->assertForbidden();
    }
}
