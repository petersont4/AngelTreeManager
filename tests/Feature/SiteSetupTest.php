<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteSetupTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    /** @return array<string> */
    private function siteSetupMenuFor(string $role): array
    {
        $this->actingAs(User::factory()->create()->assignRole($role));

        $group = collect(Filament::getNavigation())->first(fn ($group) => $group->getLabel() === 'Site setup');

        return collect($group?->getItems())->map(fn ($item) => $item->getLabel())->values()->all();
    }

    public function test_administrators_see_every_page(): void
    {
        $this->assertSame(
            ['Program years', 'Locations', 'Users', 'Permission levels', 'Default colors', 'Waiting room videos'],
            $this->siteSetupMenuFor(Role::ADMINISTRATOR),
        );
    }

    public function test_others_see_only_the_pages_they_have_access_to(): void
    {
        $this->assertSame(['Program years', 'Locations'], $this->siteSetupMenuFor('Volunteer'));
    }

    public function test_the_section_comes_last_and_starts_closed(): void
    {
        $this->siteSetupMenuFor(Role::ADMINISTRATOR);

        $section = collect(Filament::getNavigation())->last();

        $this->assertSame('Site setup', $section->getLabel());
        $this->assertTrue($section->isCollapsed());
    }
}
