<?php

namespace Tests\Feature;

use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VersionTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    public function test_the_version_is_three_numbers(): void
    {
        // The release workflow looks for the number in this form.
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', config('app.version'));
    }

    public function test_pages_show_the_version_once_someone_is_logged_in(): void
    {
        $version = 'Version '.config('app.version');

        $this->get('/login')->assertOk()->assertDontSee($version);

        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        foreach (['/', '/profile', '/colors'] as $url) {
            $this->get($url)->assertOk()->assertSee($version);
        }
    }

    public function test_pages_for_the_printer_do_not_show_the_version(): void
    {
        ProgramYear::factory()->create()->makeCurrent();
        $this->actingAs(User::factory()->create()->assignRole(Role::ADMINISTRATOR));

        $this->get('/tags/test-sheet')->assertOk()->assertDontSee('Version '.config('app.version'));
    }
}
