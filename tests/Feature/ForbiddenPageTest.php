<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ForbiddenPageTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    /** @return array<string, array{string}> */
    public static function pagesAVolunteerCannotOpen(): array
    {
        return [
            'a list' => ['/users'],
            'a form' => ['/locations/create'],
            'a page of its own' => ['/receive-donations'],
            'a page without the site\'s layout' => ['/tags/test-sheet'],
        ];
    }

    #[DataProvider('pagesAVolunteerCannotOpen')]
    public function test_a_forbidden_page_keeps_the_navigation(string $url): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        $this->get($url)
            ->assertForbidden()
            ->assertSee("You can't open this page", escape: false)
            ->assertSee('id="fi-main-sidebar"', escape: false)
            ->assertSee('href="'.url('/locations').'"', escape: false)
            ->assertDontSee('href="'.url('/users').'"', escape: false)
            ->assertSee('Version '.config('app.version'))
            ->assertSee('data-update-uri=', escape: false);
    }

    /** Otherwise Livewire checks the forbidden page's own permission again on every search, and refuses it. */
    public function test_the_search_bar_belongs_to_a_page_that_can_be_opened(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        $html = $this->get('/tags/test-sheet')->assertForbidden()->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);
        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $snapshot) {
            $memo = json_decode(html_entity_decode($snapshot), true)['memo'];
            $this->assertSame(['/', ['uri' => '/', 'domain' => null]], [$memo['path'], $memo['route']]);
        }
    }

    public function test_it_offers_a_way_out_when_the_menu_is_nearly_empty(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Role::findOrCreate('Nothing')));

        $this->get('/locations')
            ->assertForbidden()
            ->assertSee('Go to the dashboard')
            ->assertSee(url('/logout'))
            ->assertDontSee('href="'.url('/locations').'"', escape: false);
        $this->get('/')->assertOk();
    }

    public function test_a_deactivated_user_does_not_get_the_navigation(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => false])->assignRole('Administrator'));

        $this->get('/locations')
            ->assertForbidden()
            ->assertDontSee('fi-main-sidebar', escape: false);
    }

    public function test_background_requests_do_not_get_a_whole_page(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        $this->get('/users', ['X-Livewire' => '1'])
            ->assertForbidden()
            ->assertDontSee('fi-main-sidebar', escape: false);
        $this->getJson('/users')->assertForbidden()->assertJsonStructure(['message']);
    }
}
