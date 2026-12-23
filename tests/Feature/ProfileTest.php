<?php

namespace Tests\Feature;

use App\Enums\ColorScheme;
use App\Filament\Auth\EditProfile;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['email' => null])->assignRole('Volunteer');
        $this->actingAs($this->user);
    }

    public function test_the_page_has_the_menu_and_three_sections(): void
    {
        $this->get('/profile')
            ->assertOk()
            ->assertSee('fi-sidebar-nav')
            ->assertSeeInOrder(['Your details', 'Current password', 'New password', 'Your colors']);
    }

    public function test_tab_skips_the_eye_buttons_of_password_boxes(): void
    {
        preg_match_all('/<button[^>]*x-ref="(?:show|hide)PasswordAction"[^>]*>/', $this->get('/profile')->getContent(), $eyes);

        // Two for each of the three boxes: one shows the password, the other hides it again.
        $this->assertCount(6, $eyes[0]);
        foreach ($eyes[0] as $eye) {
            $this->assertStringContainsString('tabindex="-1"', $eye);
        }
    }

    public function test_a_name_is_saved_without_a_password(): void
    {
        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Pat'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified('Your details are saved')
            ->assertDispatched('refresh-topbar');

        $this->assertSame('Pat', $this->user->fresh()->name);
    }

    public function test_a_new_username_or_email_needs_the_current_password(): void
    {
        $page = Livewire::test(EditProfile::class)
            ->fillForm(['username' => 'Pat.Smith', 'email' => 'Pat@example.com'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword' => 'required'])
            ->fillForm(['currentPassword' => 'wrong'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);
        $this->assertNull($this->user->fresh()->email);

        $page->fillForm(['currentPassword' => 'password'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertFormSet(['username' => 'pat.smith', 'email' => 'pat@example.com'])
            ->assertFormFieldHidden('currentPassword');
        $this->assertSame('pat.smith', $this->user->fresh()->username);
        $this->assertSame('pat@example.com', $this->user->fresh()->email);

        // The next change asks again.
        $page->fillForm(['username' => 'pat'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword' => 'required']);
    }

    public function test_a_new_password_needs_the_current_one_and_the_same_password_twice(): void
    {
        $page = Livewire::test(EditProfile::class)
            ->call('savePassword')
            ->assertHasFormErrors(['currentPassword', 'password', 'passwordConfirmation'], 'passwordForm')
            ->fillForm(['currentPassword' => 'wrong', 'password' => 'a-new-password', 'passwordConfirmation' => 'something-else'], 'passwordForm')
            ->call('savePassword')
            ->assertHasFormErrors(['currentPassword', 'passwordConfirmation' => 'same'], 'passwordForm');
        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));

        $page->fillForm(['currentPassword' => 'password', 'passwordConfirmation' => 'a-new-password'], 'passwordForm')
            ->call('savePassword')
            ->assertHasNoFormErrors([], 'passwordForm')
            ->assertNotified('Your password is changed')
            ->assertSet('passwordData.password', null)
            ->assertSet('passwordData.currentPassword', null);
        $this->assertTrue(Hash::check('a-new-password', $this->user->fresh()->password));
    }

    public function test_the_current_password_cannot_be_guessed_over_and_over(): void
    {
        $page = Livewire::test(EditProfile::class)
            ->fillForm(['currentPassword' => 'wrong', 'password' => 'a-new-password', 'passwordConfirmation' => 'a-new-password'], 'passwordForm');

        foreach (range(1, 5) as $try) {
            $page->call('savePassword');
        }

        $page->fillForm(['currentPassword' => 'password'], 'passwordForm')->call('savePassword');
        $this->assertTrue(Hash::check('password', $this->user->fresh()->password));
    }

    public function test_saving_one_section_leaves_the_others_as_they_were(): void
    {
        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Not saved yet'])
            ->fillForm(['color_scheme' => ColorScheme::Purple->value], 'colorsForm')
            ->call('saveColors')
            ->assertHasNoFormErrors([], 'colorsForm')
            ->assertFormSet(['name' => 'Not saved yet']);

        $this->assertSame(ColorScheme::Purple, $this->user->fresh()->color_scheme);
        $this->assertSame($this->user->name, $this->user->fresh()->name);
    }
}
