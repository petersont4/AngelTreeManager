<?php

namespace Tests\Feature;

use App\Enums\NoteType;
use App\Filament\Resources\Families\Pages\CreateFamily;
use App\Filament\Resources\Families\Pages\EditFamily;
use App\Filament\Resources\Families\Pages\ListFamilies;
use App\Filament\Resources\Families\Pages\ViewFamily;
use App\Filament\Resources\ProgramYears\Pages\EditProgramYear;
use App\Models\Child;
use App\Models\Family;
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
        $page = Livewire::test(CreateFamily::class)
            ->fillForm($this->answers([
                'children' => [$this->child(), $this->child(['first_name' => 'Ben', 'gender' => 'boy'])],
                'householdMembers' => [['first_name' => 'Rosa', 'last_name' => 'Sample', 'birthday' => '1957-03-02', 'relationship' => 'Grandparent', 'phone' => '555 555 0101', 'email' => 'rosa@example.com']],
            ]))
            ->call('finish')
            ->assertHasNoFormErrors();

        $family = Family::sole();
        $page->assertRedirect("/families/{$family->id}?registered=1");
        $this->assertTrue($family->isComplete());
        $this->assertSame('27001', $family->full_number);
        $this->assertSame('Mother', $family->guardian_relationship);
        $this->assertSame('1990-02-03', $family->guardian_birthday->toDateString());
        $this->assertSame('1 Test Street, Springfield, IL 62701', $family->full_address);
        $this->assertSame(['27001-0001', '27001-0002'], $family->children->map->full_number->all());
        $this->assertSame([1 => 'Art set', 2 => 'Soccer ball'], $family->children[1]->wishes->pluck('description', 'position')->all());
        $this->assertSame('(555)555-0101', $family->householdMembers->sole()->phone);

        $this->get("/families/{$family->id}?registered=1")->assertOk()
            ->assertSee('Family 27001 is registered')->assertSee('Maria Example')->assertSee('Saturday, December 18 at 9:00 AM')
            ->assertSee('Register another family')->assertSee('27001-0002');
        $this->get("/families/{$family->id}")->assertOk()
            ->assertSee('View Family 27001')->assertSee('Saturday, December 18 at 9:00 AM')
            ->assertDontSee('Register another family');
        $this->get("/families/{$family->id}/pickup")->assertRedirect("/families/{$family->id}");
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
            ->fillForm($this->answers(['guardian_first_name' => 'Fifth']))
            ->call('finish')
            ->assertNotified('There are no open pickup times left')
            ->assertRedirect('/families');

        $fifth = Family::firstWhere('guardian_first_name', 'Fifth');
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
            ->fillForm(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example', 'children' => [['first_name' => 'Ana']]])
            ->call('finish')
            ->assertHasFormErrors(['guardian_relationship', 'address', 'city', 'state', 'zip', 'phone', 'id_checked', 'children.0.birthday', 'children.0.gender', 'children.0.shirt_size', 'children.0.wishes.0.description', 'children.0.wishes.1.description'])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect('/families');

        $family = Family::sole();
        $this->assertFalse($family->isComplete());
        $this->assertNull($family->pickup_at);
        $this->get("/families/{$family->id}")->assertOk()->assertSee('Not finished')->assertDontSee('Pickup details')->assertDontSee('Scan the appointment card');
        Livewire::test(ViewFamily::class, ['record' => $family->id])->call('addPaperForm', 'APMT-0000-0000')->assertForbidden();

        $childId = $family->children->sole()->id;
        $wishIds = $family->children->sole()->wishes->modelKeys();

        Livewire::test(EditFamily::class, ['record' => $family->id])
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
            ->assertRedirect("/families/{$family->id}?registered=1");

        $family->refresh();
        $this->assertTrue($family->isComplete());
        $this->assertSame($childId, $family->children->sole()->id);
        $this->assertSame(1, $family->children->sole()->number);
        $this->assertSame($wishIds, $family->children->sole()->wishes->modelKeys());
    }

    public function test_an_interview_can_be_saved_before_getting_to_the_children(): void
    {
        Livewire::test(CreateFamily::class)
            ->fillForm(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example'])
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

    public function test_the_form_has_one_registration_note_for_the_family_and_for_each_child(): void
    {
        $family = $this->register([
            'registrationNote' => ['body' => 'Speaks Spanish'],
            'children' => [
                $this->child(['registrationNote' => ['body' => 'Allergic to wool']]),
                $this->child(['first_name' => 'Ben']),
            ],
        ]);
        $author = auth()->user();
        [$ana, $ben] = $family->children;

        $this->assertSame(NoteType::Registration, $family->notes->sole()->type);
        $this->assertSame('Speaks Spanish', $family->notes->sole()->body);
        $this->assertSame(NoteType::Registration, $ana->notes->sole()->type);
        $this->assertTrue($ana->notes->sole()->user->is($author));
        $this->assertCount(0, $ben->notes);

        // Another kind of note, as later parts of the program will add, is left alone by the form.
        DB::table('notes')->insert(['child_id' => $ana->id, 'type' => 'other', 'body' => 'Something else']);

        Livewire::test(EditFamily::class, ['record' => $family->id])
            ->assertFormSet(['registrationNote.body' => 'Speaks Spanish'])
            ->set('data.registrationNote.body', '')
            ->set("data.children.record-{$ana->id}.registrationNote.body", 'Allergic to wool and nuts')
            ->call('finish')
            ->assertHasNoFormErrors();

        $this->assertNull($family->fresh()->registrationNote);
        $this->assertSame(['Allergic to wool and nuts', 'Something else'], $ana->notes()->pluck('body')->all());
    }

    public function test_blank_forms_are_printed_with_a_different_barcode_each(): void
    {
        Livewire::test(ListFamilies::class)->assertActionVisible('blankForms');
        $this->post('/families/blank-forms', ['count' => 0])->assertSessionHasErrors('count');
        $page = $this->post('/families/blank-forms', ['count' => 3]);

        $forms = PaperForm::all();
        $page->assertRedirect('/families/blank-forms/'.$forms[0]->batch);
        $this->assertCount(3, $forms->pluck('code')->unique());

        $page = $this->get('/families/blank-forms/'.$forms[0]->batch)->assertOk();
        $forms->each(fn (PaperForm $form) => $page->assertSee(Barcode::readable($form->code)));
        $this->assertSame(3, substr_count($page->getContent(), '<svg'));
        $this->get('/families/blank-forms/unknown')->assertNotFound();
    }

    public function test_staff_link_a_paper_form_to_the_family_by_its_barcode(): void
    {
        PaperForm::createBatch(2);
        [$form, $spare] = PaperForm::all();
        $family = $this->register();
        $other = $this->register();
        $noForm = fn () => Livewire::test(ListFamilies::class)->filterTable('no_paper_form');
        $noForm()->assertCanSeeTableRecords([$family, $other])->assertTableActionVisible('scanCard', $family);
        Livewire::test(ListFamilies::class)->assertActionHasUrl(TestAction::make('scanCard')->table($family), url("/families/{$family->id}?scan=1"));
        $this->get("/families/{$family->id}?scan=1")->assertSee('$nextTick(() => start())', false);
        $this->get("/families/{$family->id}")->assertSee('Scan the appointment card')->assertDontSee('$nextTick(() => start())', false);

        Livewire::test(ViewFamily::class, ['record' => $family->id])
            ->call('addPaperForm', 'APMT-0000-0000')
            ->assertNotified('That is not one of the printed cards')
            // Typed by hand, so the case and dashes do not matter.
            ->call('addPaperForm', Str::lower(Barcode::readable($form->code)))
            ->assertRedirect("/families/{$family->id}");
        $this->assertTrue($family->paperForms->sole()->is($form));
        Livewire::test(ListFamilies::class)->assertActionHidden(TestAction::make('scanCard')->table($family));

        Livewire::test(ViewFamily::class, ['record' => $other->id])
            ->call('addPaperForm', $form->code)
            ->assertNotified('That card belongs to another family');
        $this->assertCount(0, $other->fresh()->paperForms);

        $noForm()->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$family]);
        Livewire::test(ListFamilies::class)->searchTable($form->code)
            ->assertCanSeeTableRecords([$family])->assertCanNotSeeTableRecords([$other]);

        // A family can have several, and any of them finds it.
        Livewire::test(ViewFamily::class, ['record' => $family->id])
            ->assertDontSee('Scan the appointment card')
            ->callAction(TestAction::make('addAnotherCard')->schemaComponent(schema: 'content'))
            ->assertSee('Scan the appointment card')
            ->call('addPaperForm', $spare->code);
        $this->assertSame([$form->id, $spare->id], $family->fresh()->paperForms->modelKeys());
        $this->assertSame([$family->id], Family::query()->search($form->code)->pluck('id')->all());
        $this->assertSame([$family->id], Family::query()->search($spare->code)->pluck('id')->all());

        // A lost one can be removed, and no longer finds the family.
        Livewire::test(ViewFamily::class, ['record' => $family->id])
            ->callAction(TestAction::make("removeCard{$form->id}")->schemaComponent("card{$form->id}", schema: 'content'))
            ->assertNotified('Appointment card removed')
            ->assertRedirect("/families/{$family->id}");
        $this->assertTrue($family->fresh()->paperForms->sole()->is($spare));
        $this->assertSame(0, Family::query()->search($form->code)->count());

        // Right after the interview, the page stays the one that offers to register the next family.
        $third = $this->register();
        PaperForm::createBatch(1);
        Livewire::withQueryParams(['registered' => 1])->test(ViewFamily::class, ['record' => $third->id])
            ->call('addPaperForm', PaperForm::latest('id')->first()->code)
            ->assertRedirect("/families/{$third->id}?registered=1");
    }

    public function test_the_guardians_last_name_is_filled_in_for_everyone_else(): void
    {
        $page = Livewire::test(CreateFamily::class);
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
        Livewire::test(CreateFamily::class)
            ->set('data.guardian_first_name', 'Maria')
            ->set('data.guardian_last_name', 'Example')
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertSame(0, Family::sole()->children()->count());

        // Later, a new name for the guardian does not rename children already saved.
        $family = $this->register();
        $page = Livewire::test(EditFamily::class, ['record' => $family->id])->set('data.guardian_last_name', 'New');
        $this->assertSame(['Example'], array_values(array_column($page->get('data.children'), 'last_name')));
    }

    public function test_changing_a_finished_family_adds_a_note_of_what_changed(): void
    {
        $family = $this->register();
        $this->assertCount(0, $family->changeNotes);
        $child = $family->children->sole();

        Livewire::test(EditFamily::class, ['record' => $family->id])
            ->set('data.phone', '(555)555-0199')
            ->set('data.email', 'maria@example.com')
            ->set("data.children.record-{$child->id}.shirt_size", '8')
            ->set("data.children.record-{$child->id}.wishes.record-{$child->wishes[0]->id}.description", 'Red bicycle')
            ->call('finish')
            ->assertHasNoFormErrors();

        $note = $family->changeNotes()->sole();
        $this->assertSame(auth()->id(), $note->user_id);
        $this->assertSame([
            'Phone number: "(555)555-0100" changed to "(555)555-0199"',
            'Email address: added "maria@example.com"',
            'Child Ana Example, shirt size: "6" changed to "8"',
            'Child Ana Example, first wish: "Art set" changed to "Red bicycle"',
        ], explode("\n", $note->body));
        $this->get("/families/{$family->id}")->assertSee('Phone number: "(555)555-0100" changed to "(555)555-0199"')->assertSee('by '.auth()->user()->name);

        // Saving without changing anything, or with a mistake, adds nothing.
        Livewire::test(EditFamily::class, ['record' => $family->id])->call('finish')->assertHasNoFormErrors();
        Livewire::test(EditFamily::class, ['record' => $family->id])->set('data.phone', '')->call('finish')->assertHasFormErrors(['phone']);

        Livewire::test(EditFamily::class, ['record' => $family->id])->set('data.phone', '555-0100')->call('finish')->assertHasFormErrors(['phone']);
        $this->assertSame(1, $family->changeNotes()->count());

        // Children who come and go, and cards.
        Livewire::test(EditFamily::class, ['record' => $family->id])
            ->set('data.children', [$this->child(['first_name' => 'Ben'])])
            ->call('finish')
            ->assertHasNoFormErrors();
        $this->assertSame("Child Ana Example: removed\nChild Ben Example: added", $family->changeNotes()->first()->body);

        PaperForm::createBatch(1);
        Livewire::test(ViewFamily::class, ['record' => $family->id])->call('addPaperForm', PaperForm::sole()->code);
        $this->assertStringStartsWith('APMT-', Barcode::readable(PaperForm::sole()->code));
        $this->assertSame('Appointment card '.Barcode::readable(PaperForm::sole()->code).': added', $family->changeNotes()->first()->body);
    }

    public function test_an_unfinished_interview_gets_no_notes_of_changes(): void
    {
        Livewire::test(CreateFamily::class)
            ->fillForm(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example', 'children' => []])
            ->call('create');

        Livewire::test(EditFamily::class, ['record' => Family::sole()->id])
            ->fillForm($this->answers())
            ->call('finish')
            ->assertHasNoFormErrors();

        $this->assertTrue(Family::sole()->isComplete());
        $this->assertCount(0, Family::sole()->changeNotes);
    }

    public function test_an_address_already_registered_this_year_gives_a_warning(): void
    {
        $old = Family::factory()->for(ProgramYear::factory()->create(['year' => 2026]))->create(['address' => '12 Oak Street', 'zip' => '62701']);
        $first = $this->register(['address' => '12 Oak Street']);

        Livewire::test(CreateFamily::class)
            ->fillForm($this->answers(['address' => '14 Oak Street']))
            ->assertDontSee('already registered')
            ->fillForm(['address' => '12 oak st.'])
            ->assertSee('already registered')
            // The name links to that family. Its number is left out.
            ->assertSee("/families/{$first->id}\"", escape: false)
            ->assertDontSee($first->full_number)
            ->assertDontSee("/families/{$old->id}\"", escape: false)
            // The same street in another town is a different address.
            ->fillForm(['zip' => '10001'])
            ->assertDontSee('already registered')
            ->fillForm(['zip' => '62701-1234'])
            ->assertSee('already registered')
            // Only a warning: it can still be finished.
            ->call('finish')
            ->assertHasNoFormErrors();

        $this->get("/families/{$first->id}/edit")->assertSee('already registered');
        $this->get("/families/{$old->id}")->assertDontSee('already registered');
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

    public function test_a_birthday_has_to_be_possible_and_gives_the_age(): void
    {
        foreach (['2027-11-06', '0201-05-01'] as $birthday) {
            Livewire::test(CreateFamily::class)
                ->fillForm($this->answers(['children' => [$this->child(['birthday' => $birthday])]]))
                ->call('finish')
                ->assertHasFormErrors(['children.0.birthday']);
        }

        $this->assertSame(0, $this->register(['children' => [$this->child(['birthday' => '2027-11-05'])]])->children->sole()->age);
    }

    public function test_the_guardians_birthday_is_optional(): void
    {
        $family = $this->register(['guardian_birthday' => null]);

        $this->assertTrue($family->isComplete());
        $this->assertNull($family->guardian_birthday);
    }

    public function test_an_older_child_gives_a_warning_but_can_be_registered(): void
    {
        $this->year->update(['child_age_limit' => 10]);

        Livewire::test(CreateFamily::class)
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

    public function test_families_are_found_by_name_phone_child_or_number(): void
    {
        $ana = $this->register(['guardian_first_name' => 'Maria', 'guardian_last_name' => 'Example', 'phone' => '(555)555-0111']);
        $ben = $this->register(['guardian_first_name' => 'Paul', 'guardian_last_name' => 'Sample', 'phone' => '(555)555-0122', 'children' => [$this->child(['first_name' => 'Ben'])]]);

        foreach (['paul', 'paul sam', 'ben exa', '0122', '555-555-0122', '5555550122', 'ben', '27002', '27002-0002'] as $search) {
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

    public function test_long_names_wrap_so_they_do_not_push_other_columns_off_the_screen(): void
    {
        foreach (['guardian_name', 'children.name', 'pickup_at'] as $column) {
            Livewire::test(ListFamilies::class)->assertTableColumnExists($column, fn (TextColumn $column) => $column->canWrap());
        }
    }

    public function test_clicking_a_row_opens_the_view_page(): void
    {
        $family = $this->register();

        $table = Livewire::test(ListFamilies::class)
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionVisible('edit', $family)
            ->instance()->getTable();

        $this->assertSame("/families/{$family->id}", parse_url($table->getRecordUrl($family), PHP_URL_PATH));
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
        Livewire::test(ViewFamily::class, ['record' => $moved->id])->callAction('newPickupTime')
            ->assertNotified('New pickup time: Sunday, December 19 at 9:00 AM')
            ->assertRedirect("/families/{$moved->id}");

        $this->assertSame('2027-12-19 09:00', $moved->fresh()->pickup_at->format('Y-m-d H:i'));
    }

    public function test_only_an_unfinished_interview_can_be_deleted_and_its_numbers_are_not_reused(): void
    {
        $finished = $this->register();
        $this->assertFalse(auth()->user()->can('delete', $finished));

        Livewire::test(CreateFamily::class)
            ->fillForm(['guardian_first_name' => 'Test', 'guardian_last_name' => 'Mistake', 'children' => [['first_name' => 'X']]])
            ->call('create');
        Livewire::test(EditFamily::class, ['record' => Family::firstWhere('guardian_last_name', 'Mistake')->id])->callAction('delete');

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
        $urls = ['/families', '/families/create', '/families/blank-forms/'.PaperForm::createBatch(1), "/families/{$family->id}", "/families/{$family->id}/edit"];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));
        foreach ($urls as $url) {
            $this->get($url)->assertForbidden();
        }

        auth()->logout();
        $this->get('/families/blank-forms/x')->assertRedirect('/login');
    }

    public function test_an_id_can_be_scanned_while_interviewing_but_the_photo_is_not_a_form_field(): void
    {
        $family = $this->register();

        // Every page has one for the scan button at the top. The pages with a form also have one for the ID, and a family without an appointment card has one for that.
        foreach (['/families/create' => 2, "/families/{$family->id}/edit" => 2, "/families/{$family->id}" => 2] as $url => $count) {
            $inputs = str($this->get($url)->assertOk()->getContent())->matchAll('/<input type="file"[^>]*>/');

            $this->assertCount($count, $inputs);
            $this->assertStringNotContainsString('name=', $inputs->join(''));
            $this->assertStringNotContainsString('wire:', $inputs->join(''));
        }
    }

    public function test_there_is_no_registration_without_a_current_year(): void
    {
        $this->year->forceFill(['is_current' => false])->save();

        $this->get('/families')->assertOk();
        $this->get('/families/create')->assertForbidden();
    }
}
