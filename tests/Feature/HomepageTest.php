<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Filament\Auth\Login;
use App\Filament\Pages\Homepage;
use App\Filament\Resources\ForgottenAngels\Pages\ListForgottenAngels;
use App\Filament\Resources\Households\Pages\ListHouseholds;
use App\Filament\Resources\Tags\Pages\ListTags;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HomepageTest extends TestCase
{
    use RefreshDatabase;

    private const BUTTONS = [
        'Register household', 'Print appointment cards', 'Print gift tags', 'Print Forgotten Angel tags', 'Receive donations',
        'Leftover tags', 'Print bag tags', 'Bag ready', 'Check-in', 'Up next', 'Gift cards',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function actingWith(Permission ...$permissions): void
    {
        $this->actingAs(User::factory()->create()->givePermissionTo($permissions));
    }

    private function setUpYear(): void
    {
        ProgramYear::factory()->create()->makeCurrent();
    }

    public function test_it_opens_after_login(): void
    {
        $user = User::factory()->create()->assignRole('Staff');

        Livewire::test(Login::class)
            ->fillForm(['login' => $user->username, 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect('/');

        $this->get('/')->assertOk()->assertSeeLivewire(Homepage::class);
        $this->get('/dashboard')->assertOk()->assertSee('Dashboard');
    }

    public function test_staff_see_every_button_and_each_one_opens(): void
    {
        $this->setUpYear();
        $this->actingAs(User::factory()->create()->assignRole('Staff'));

        $page = Livewire::test(Homepage::class)->assertSeeInOrder(self::BUTTONS);

        preg_match_all('/<a href="([^"]+)" class="big-button/', $page->html(), $links);
        $this->assertCount(count(self::BUTTONS), $links[1]);

        foreach ($links[1] as $link) {
            $this->get(html_entity_decode($link))->assertOk();
        }
    }

    public function test_the_print_buttons_open_their_windows(): void
    {
        $this->setUpYear();
        $this->actingAs(User::factory()->create()->assignRole('Staff'));

        Livewire::withQueryParams(['action' => 'blankForms'])->test(ListHouseholds::class)
            ->call('mountAction', 'blankForms')->assertActionMounted('blankForms');
        Livewire::withQueryParams(['action' => 'printPendingTags'])->test(ListTags::class)
            ->call('mountAction', 'printPendingTags')->assertActionMounted('printPendingTags');
        Livewire::withQueryParams(['action' => 'printForgottenAngels'])->test(ListForgottenAngels::class)
            ->call('mountAction', 'printForgottenAngels')->assertActionMounted('printForgottenAngels');
        Livewire::withQueryParams(['action' => 'printNewBagTags'])->test(ListHouseholds::class)
            ->call('mountAction', 'printNewBagTags')
            ->assertNotified('Every finished registration already has a bag tag');
    }

    /** @param  list<string>  $buttons */
    #[DataProvider('buttonsPerPermission')]
    public function test_people_only_see_what_they_may_start(array $permissions, array $buttons): void
    {
        $this->setUpYear();
        $this->actingWith(...$permissions);

        $page = Livewire::test(Homepage::class);

        foreach (self::BUTTONS as $button) {
            in_array($button, $buttons)
                ? $page->assertSeeHtml("<strong>{$button}</strong>")
                : $page->assertDontSeeHtml("<strong>{$button}</strong>");
        }
    }

    public static function buttonsPerPermission(): array
    {
        return [
            'households' => [[Permission::ManageHouseholds], ['Register household', 'Print appointment cards']],
            'only looking' => [[Permission::ViewHouseholds, Permission::ViewTags], []],
            'tags' => [[Permission::PrintTags], ['Print gift tags', 'Print Forgotten Angel tags']],
            'tags and households' => [[Permission::PrintTags, Permission::ViewHouseholds], ['Print gift tags', 'Print Forgotten Angel tags', 'Print bag tags']],
            'donations' => [[Permission::ReceiveDonations], ['Receive donations', 'Leftover tags']],
            'bags' => [[Permission::MarkBagsReady], ['Bag ready']],
            'pickup day' => [[Permission::RunPickup], ['Check-in', 'Up next', 'Gift cards']],
        ];
    }

    public function test_volunteers_see_the_workflows_they_help_with(): void
    {
        $this->setUpYear();
        $this->actingAs(User::factory()->create()->assignRole('Volunteer'));

        $html = Livewire::test(Homepage::class)->html();

        preg_match_all('/<strong>([^<]+)<\/strong>/', $html, $buttons);
        $this->assertSame(['Receive donations', 'Leftover tags', 'Bag ready'], $buttons[1]);
    }

    public function test_people_with_nothing_to_start_are_pointed_to_the_menu(): void
    {
        $this->setUpYear();
        $this->actingWith(Permission::ViewLocations);

        $this->get('/')->assertOk()->assertSee('Nothing to start here');
    }

    public function test_without_a_year_it_asks_to_set_one_up(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Role::ADMINISTRATOR));
        Livewire::test(Homepage::class)
            ->assertSee('Set up a new year')
            ->assertDontSee('Receive donations');

        $this->actingWith(Permission::ReceiveDonations);
        Livewire::test(Homepage::class)
            ->assertSee('Ask an administrator')
            ->assertDontSee('Set up a new year');
    }

    public function test_only_an_account_for_one_display_goes_to_its_screen(): void
    {
        $this->actingWith(Permission::ViewWarehouseDisplay);
        $this->get('/')->assertRedirect('/warehouse-display');

        $this->actingWith(Permission::ViewWaitingRoomDisplay);
        $this->get('/')->assertRedirect('/waiting-room-display');

        $this->actingWith(Permission::ViewWarehouseDisplay, Permission::ViewWaitingRoomDisplay);
        $this->get('/')->assertOk();

        $this->actingWith(Permission::ViewWarehouseDisplay, Permission::RunPickup);
        $this->get('/')->assertOk();
    }
}
