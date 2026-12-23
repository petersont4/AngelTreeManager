<?php

namespace Tests\Feature;

use App\Enums\ColorScheme;
use App\Filament\Auth\EditProfile;
use App\Filament\Pages\DefaultColors;
use App\Models\Role;
use App\Models\SiteSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Support\Colors\Color;
use Filament\Support\View\Components\ButtonComponent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ColorsTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private function userWithRole(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    private function save(): TestAction
    {
        return TestAction::make('save')->schemaComponent(schema: 'content');
    }

    /** Load a page like a new request does, and check its main color. */
    private function assertPageIsColored(ColorScheme $scheme, string $url): void
    {
        // Filament works out the colors once per request, but a test makes several in one go.
        $this->app->forgetScopedInstances();
        Facade::clearResolvedInstances();

        $html = $this->get($url)->assertOk()->getContent();

        $this->assertStringContainsString(
            '--primary-600:'.Color::convertToOklch($scheme->shades()[600]),
            Str::between($html, '<style>', '</head>'),
        );
    }

    public function test_the_site_starts_out_red_and_the_login_page_uses_the_sites_default(): void
    {
        $this->assertPageIsColored(ColorScheme::Red, '/login');

        SiteSetting::current()->changeColorScheme(ColorScheme::Blue);
        $this->assertPageIsColored(ColorScheme::Blue, '/login');
    }

    public function test_someone_picks_colors_that_only_they_see(): void
    {
        $user = $this->userWithRole('Volunteer');
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->assertSchemaStateSet(['color_scheme' => ColorScheme::Red], 'colorsForm')
            ->fillForm(['color_scheme' => ColorScheme::Purple->value], 'colorsForm')
            ->call('saveColors')
            ->assertHasNoFormErrors([], 'colorsForm')
            ->assertNotified('Your colors are saved');

        $this->assertSame(ColorScheme::Purple, $user->fresh()->color_scheme);

        $this->actingAs($user->fresh());
        $this->assertPageIsColored(ColorScheme::Purple, '/');

        $this->actingAs($this->userWithRole('Volunteer'));
        $this->assertPageIsColored(ColorScheme::Red, '/');
    }

    public function test_picking_a_color_that_does_not_exist_is_refused(): void
    {
        $user = $this->userWithRole('Volunteer');
        $this->actingAs($user);

        Livewire::test(EditProfile::class)
            ->fillForm(['color_scheme' => 'plaid'], 'colorsForm')
            ->call('saveColors')
            ->assertHasFormErrors(['color_scheme'], 'colorsForm');

        $this->assertNull($user->fresh()->color_scheme);
    }

    public function test_changing_the_sites_default_warns_and_then_replaces_everyones_choice(): void
    {
        $volunteer = $this->userWithRole('Volunteer');
        $volunteer->color_scheme = ColorScheme::Purple;
        $volunteer->save();

        $admin = $this->userWithRole(Role::ADMINISTRATOR);
        $admin->color_scheme = ColorScheme::Green;
        $admin->save();
        $this->actingAs($admin);

        Livewire::test(DefaultColors::class)
            ->assertSchemaStateSet(['color_scheme' => ColorScheme::Red])
            ->fillForm(['color_scheme' => ColorScheme::Blue->value])
            ->mountAction($this->save())
            ->assertMountedActionModalSee('2 people have picked their own')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('The colors are changed for everyone');

        $this->assertSame(ColorScheme::Blue, SiteSetting::current()->color_scheme);
        $this->assertNull($volunteer->fresh()->color_scheme);
        $this->assertNull($admin->fresh()->color_scheme);

        // Afterwards people can pick their own again.
        $this->actingAs($volunteer->fresh());
        Livewire::test(EditProfile::class)
            ->assertSchemaStateSet(['color_scheme' => ColorScheme::Blue], 'colorsForm')
            ->fillForm(['color_scheme' => ColorScheme::Red->value], 'colorsForm')
            ->call('saveColors');

        $this->assertSame(ColorScheme::Red, $volunteer->fresh()->color_scheme);
        $this->assertSame(1, SiteSetting::count());
    }

    public function test_saving_the_same_default_again_keeps_everyones_choice(): void
    {
        $volunteer = $this->userWithRole('Volunteer');
        $volunteer->color_scheme = ColorScheme::Purple;
        $volunteer->save();
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(DefaultColors::class)
            ->callAction($this->save())
            ->assertNotified('Nothing changed');

        $this->assertSame(ColorScheme::Purple, $volunteer->fresh()->color_scheme);
    }

    public function test_a_choice_is_previewed_before_it_is_saved(): void
    {
        $this->actingAs($this->userWithRole('Volunteer'));

        Livewire::test(EditProfile::class)
            ->assertSeeHtml('x-on:change="preview($event.target.value)"')
            ->assertSeeHtml('#ef3e42');
    }

    public function test_the_old_colors_page_leads_to_the_profile(): void
    {
        $this->get('/colors')->assertRedirect('/login');

        $this->actingAs($this->userWithRole('Volunteer'));
        $this->get('/colors')->assertRedirect('/profile');
    }

    public function test_a_default_that_does_not_exist_is_refused(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(DefaultColors::class)
            ->fillForm(['color_scheme' => 'plaid'])
            ->callAction($this->save())
            ->assertHasErrors(['data.color_scheme']);

        $this->assertSame(0, SiteSetting::count());
    }

    public function test_only_administrators_can_change_the_sites_default(): void
    {
        $this->actingAs($this->userWithRole('Staff'));
        $this->get('/default-colors')->assertForbidden();

        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));
        $this->get('/default-colors')->assertOk();
    }

    public function test_buttons_are_the_main_color_with_light_text_in_every_scheme(): void
    {
        foreach (ColorScheme::cases() as $scheme) {
            $shades = array_map(Color::convertToOklch(...), $scheme->shades());
            $button = ButtonComponent::make()->getColorMap($shades);

            $this->assertSame([600, 600], [$button['bg'], $button['dark:bg']], $scheme->value);
            $this->assertLessThanOrEqual(50, max($button['text'], $button['dark:text']), $scheme->value);
        }
    }
}
