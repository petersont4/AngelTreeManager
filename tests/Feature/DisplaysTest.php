<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DisplaysTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private function actingWith(Permission ...$permissions): void
    {
        $this->actingAs(User::factory()->create()->givePermissionTo($permissions));
    }

    /** @return list<string> */
    private function menu(): array
    {
        return collect(Filament::getNavigation())
            ->flatMap(fn ($group) => collect($group->getItems())->map->getLabel())
            ->values()
            ->all();
    }

    /**
     * @param  list<Permission>  $permissions
     * @param  list<string>  $urls
     */
    #[DataProvider('displaysPerPermission')]
    public function test_one_menu_item_opens_a_page_with_the_displays_a_person_may_see(array $permissions, array $urls): void
    {
        $this->actingWith(...$permissions);

        $page = $this->get('/displays')->assertOk();

        preg_match_all('/<a href="([^"]+)" class="big-button" target="_blank"/', $page->getContent(), $links);
        $this->assertSame(array_map(url(...), $urls), $links[1]);

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $menu = $this->menu();
        $this->assertContains('Displays', $menu);
        $this->assertNotContains('Warehouse display', $menu);
        $this->assertNotContains('Waiting room display', $menu);
    }

    public static function displaysPerPermission(): array
    {
        return [
            'both' => [[Permission::ViewWarehouseDisplay, Permission::ViewWaitingRoomDisplay], ['/warehouse-display', '/waiting-room-display']],
            'warehouse' => [[Permission::ViewWarehouseDisplay], ['/warehouse-display']],
            'waiting room' => [[Permission::ViewWaitingRoomDisplay], ['/waiting-room-display']],
        ];
    }

    public function test_people_without_a_display_do_not_get_the_page(): void
    {
        $this->actingWith(Permission::ViewHouseholds);

        $this->get('/displays')->assertForbidden();
        $this->assertNotContains('Displays', $this->menu());
    }
}
