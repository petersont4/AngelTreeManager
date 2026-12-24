<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Filament\Auth\Login;
use App\Filament\Resources\Locations\LocationResource;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\ProgramYears\Pages\ListProgramYears;
use App\Filament\Resources\ProgramYears\ProgramYearResource;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Location;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    protected string $seeder = RolesAndPermissionsSeeder::class;

    protected bool $seed = true;

    private function userWithRole(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_avatars_do_not_send_names_to_an_outside_website(): void
    {
        $this->actingAs($this->userWithRole('Volunteer'))->get('/')
            ->assertSee('data:image/svg+xml', escape: false)
            ->assertDontSee('ui-avatars.com');
    }

    public function test_login_ignores_the_case_of_the_email(): void
    {
        $user = User::factory()->create(['email' => 'Tim@Example.com']);

        Livewire::test(Login::class)
            ->fillForm(['login' => 'TIM@example.com', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_people_log_in_with_their_username(): void
    {
        $user = User::factory()->create(['username' => 'tim', 'email' => null]);

        Livewire::test(Login::class)
            ->fillForm(['login' => ' Tim ', 'password' => 'password'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_deactivated_user_cannot_log_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        Livewire::test(Login::class)
            ->fillForm(['login' => $user->username, 'password' => 'password'])
            ->call('authenticate')
            ->assertHasFormErrors(['login']);

        $this->assertGuest();
    }

    public function test_a_user_deactivated_while_logged_in_loses_access(): void
    {
        $user = $this->userWithRole('Volunteer');
        $this->actingAs($user)->get('/')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/')->assertForbidden();
    }

    public function test_each_level_reaches_only_its_own_pages(): void
    {
        $this->actingAs($this->userWithRole('Volunteer'));
        $this->get('/program-years')->assertOk();
        $this->get('/receive-donations')->assertOk();
        $this->get('/bag-ready')->assertOk();
        foreach (['/households', '/tags', '/tags-not-returned', '/print-log', '/check-in', '/up-next', '/gift-cards'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/program-years/create')->assertForbidden();
        $this->get('/locations/create')->assertForbidden();
        $this->get('/users')->assertForbidden();
        $this->get('/permission-levels')->assertForbidden();

        $this->actingAs($this->userWithRole('Staff'));
        $this->get('/locations/create')->assertOk();
        $this->get('/program-years/create')->assertForbidden();

        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));
        foreach (['/program-years/create', '/locations', '/users', '/users/create', '/permission-levels/create'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_running_sites_get_the_new_volunteer_level_unless_they_changed_it(): void
    {
        $migration = require database_path('migrations/2026_12_26_100000_let_volunteers_receive_donations_and_mark_bags_ready.php');
        $volunteer = Role::findByName('Volunteer');
        $permissions = fn () => $volunteer->fresh()->permissions->pluck('name')->sort()->values()->all();

        $volunteer->syncPermissions([Permission::ViewProgramYears, Permission::ViewLocations]);
        $migration->up();
        $this->assertSame(['bags.mark-ready', 'donations.receive', 'locations.view', 'program-years.view'], $permissions());

        foreach ([[], [Permission::ViewLocations], [Permission::ViewProgramYears, Permission::ViewLocations, Permission::ViewTags]] as $changed) {
            $volunteer->syncPermissions($changed);
            $before = $permissions();
            $migration->up();
            $this->assertSame($before, $permissions());
        }

        $volunteer->delete();
        $migration->up();
        $this->assertFalse(Role::query()->where('name', 'Volunteer')->exists());
    }

    public function test_running_sites_let_staff_see_the_season_report_unless_they_changed_the_level(): void
    {
        $migration = require database_path('migrations/2026_12_30_100000_let_staff_see_the_season_report.php');
        $staff = Role::findByName('Staff');
        $canSee = fn () => $staff->fresh()->hasPermissionTo(Permission::ViewSeasonReport);

        $staff->revokePermissionTo(Permission::ViewSeasonReport);
        $migration->up();
        $this->assertTrue($canSee());

        $staff->revokePermissionTo([Permission::ViewSeasonReport, Permission::PrintTags]);
        $migration->up();
        $this->assertFalse($canSee());
    }

    public function test_an_administrator_creates_a_user_with_a_level(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Pat',
                'username' => 'Pat',
                'password' => 'a-long-password',
                'password_confirmation' => 'a-long-password',
                'role' => 'Volunteer',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $pat = User::firstWhere('username', 'pat');
        $this->assertNull($pat->email);
        $this->assertTrue($pat->hasRole('Volunteer'));
    }

    public function test_a_username_and_an_email_can_only_be_used_once_whatever_their_case(): void
    {
        User::factory()->create(['username' => 'pat', 'email' => 'pat@example.com']);
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Pat', 'username' => 'PAT', 'email' => 'PAT@example.com', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'role' => 'Volunteer'])
            ->call('create')
            ->assertHasFormErrors(['username' => 'unique', 'email' => 'unique']);
    }

    public function test_a_username_cannot_look_like_an_email_address(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(CreateUser::class)
            ->fillForm(['username' => 'pat@example.com'])
            ->call('create')
            ->assertHasFormErrors(['username' => 'regex']);
    }

    public function test_several_users_can_go_without_an_email(): void
    {
        $users = User::factory()->count(2)->create(['email' => '']);

        $this->assertSame([null, null], $users->fresh()->pluck('email')->all());
    }

    public function test_a_new_password_has_to_be_typed_twice(): void
    {
        $user = $this->userWithRole('Volunteer');
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        $page = Livewire::test(EditUser::class, ['record' => $user->id])
            ->fillForm(['password' => 'a-new-password'])
            ->call('save')
            ->assertHasFormErrors(['password_confirmation'])
            ->fillForm(['password_confirmation' => 'something-else'])
            ->call('save')
            ->assertHasFormErrors(['password_confirmation' => 'same']);
        $this->assertSame($user->password, $user->fresh()->password);

        $page->fillForm(['password_confirmation' => 'a-new-password'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue(Hash::check('a-new-password', $user->fresh()->password));
    }

    public function test_existing_accounts_get_a_username_from_their_email(): void
    {
        $migration = require database_path('migrations/2026_12_24_200000_add_username_to_users_table.php');
        $migration->down();
        foreach (['Tim+test@example.com', 'tim@example.com', 'tim2@example.com', "pat.o'neil@example.com"] as $email) {
            DB::table('users')->insert(['name' => 'Someone', 'email' => $email, 'password' => 'x']);
        }

        $migration->up();

        $this->assertSame(['tim', 'tim2', 'tim22', 'pat.oneil'], DB::table('users')->orderBy('id')->pluck('username')->all());
    }

    public function test_saving_a_user_without_a_password_keeps_the_old_one(): void
    {
        $user = $this->userWithRole('Volunteer');
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(EditUser::class, ['record' => $user->id])
            ->assertFormSet(['role' => 'Volunteer'])
            ->fillForm(['name' => 'New name', 'role' => 'Staff'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertSame(['Staff'], $user->fresh()->getRoleNames()->all());
    }

    public function test_an_administrator_cannot_change_their_own_level_or_lock_themselves_out(): void
    {
        $admin = $this->userWithRole(Role::ADMINISTRATOR);
        $this->actingAs($admin);

        Livewire::test(EditUser::class, ['record' => $admin->id])
            ->assertFormFieldIsDisabled('role')
            ->assertFormFieldIsDisabled('is_active')
            ->set('data.role', 'Volunteer')
            ->set('data.is_active', false)
            ->call('save');

        $this->assertTrue($admin->fresh()->isAdministrator());
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_a_user_manager_cannot_give_or_touch_more_access_than_their_own(): void
    {
        Role::create(['name' => 'Coordinator'])->syncPermissions([
            Permission::ManageUsers, Permission::ViewProgramYears, Permission::ViewLocations,
            Permission::ReceiveDonations, Permission::MarkBagsReady,
        ]);
        $admin = $this->userWithRole(Role::ADMINISTRATOR);
        $staff = $this->userWithRole('Staff');
        $volunteer = $this->userWithRole('Volunteer');
        $this->actingAs($this->userWithRole('Coordinator'));

        $this->get("/users/{$admin->id}/edit")->assertForbidden();
        $this->get("/users/{$staff->id}/edit")->assertForbidden();
        $this->get("/users/{$volunteer->id}/edit")->assertOk();
        $this->get('/permission-levels')->assertForbidden();

        foreach ([Role::ADMINISTRATOR, 'Staff'] as $role) {
            Livewire::test(EditUser::class, ['record' => $volunteer->id])
                ->fillForm(['role' => $role])
                ->call('save')
                ->assertHasFormErrors(['role']);
        }

        $this->assertSame(['Volunteer'], $volunteer->fresh()->getRoleNames()->all());
    }

    public function test_a_custom_level_can_be_created_and_changes_apply_at_once(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'Store lead', 'permission_names' => [Permission::ViewLocations->value]])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::findByName('Store lead');
        $user = $this->userWithRole('Store lead');
        $this->assertTrue($user->can(Permission::ViewLocations->value));

        Livewire::test(EditRole::class, ['record' => $role->id])
            ->assertFormSet(['permission_names' => [Permission::ViewLocations->value]])
            ->fillForm(['permission_names' => [Permission::ManageLocations->value]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($user->fresh()->can(Permission::ViewLocations->value));
        $this->assertTrue($user->fresh()->can(Permission::ManageLocations->value));
    }

    public function test_the_administrator_level_and_levels_in_use_are_protected(): void
    {
        $admin = $this->userWithRole(Role::ADMINISTRATOR);
        $this->userWithRole('Volunteer');

        $this->assertFalse($admin->can('update', Role::findByName(Role::ADMINISTRATOR)));
        $this->assertFalse($admin->can('delete', Role::findByName(Role::ADMINISTRATOR)));
        $this->assertFalse($admin->can('delete', Role::findByName('Volunteer')));
        $this->assertTrue($admin->can('delete', Role::findByName('Staff')));
    }

    public function test_clicking_a_level_opens_the_edit_page(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));
        $staff = Role::findByName('Staff');
        $administrator = Role::findByName(Role::ADMINISTRATOR);

        $list = Livewire::test(ListRoles::class)
            ->assertTableActionDoesNotExist('view')
            ->assertTableActionDoesNotExist('edit')
            ->assertSee('This level cannot be changed.');

        $table = $list->instance()->getTable();
        $this->assertSame(RoleResource::getUrl('edit', ['record' => $staff]), $table->getRecordUrl($staff));
        $this->assertNull($table->getRecordUrl($administrator));
        $this->assertNull($table->getRecordAction($administrator));
    }

    public function test_clicking_a_row_opens_the_edit_page_for_people_who_can_edit(): void
    {
        $administrator = $this->userWithRole(Role::ADMINISTRATOR);
        $location = Location::factory()->create();
        $year = ProgramYear::factory()->create();
        $viewer = User::factory()->create()->givePermissionTo([Permission::ViewLocations->value, Permission::ViewProgramYears->value]);

        foreach ([[ListUsers::class, UserResource::class, $viewer], [ListLocations::class, LocationResource::class, $location], [ListProgramYears::class, ProgramYearResource::class, $year]] as [$page, $resource, $record]) {
            $this->actingAs($administrator);
            $list = Livewire::test($page)->assertTableActionDoesNotExist('edit');
            $this->assertSame($resource::getUrl('edit', ['record' => $record]), $list->instance()->getTable()->getRecordUrl($record));

            if ($record === $viewer) {
                continue;
            }

            // Other people still get the View button.
            $this->actingAs($viewer);
            $list = Livewire::test($page)->assertTableActionVisible('view', $record);
            $this->assertNull($list->instance()->getTable()->getRecordUrl($record));
            $this->assertSame('view', $list->instance()->getTable()->getRecordAction($record));
        }
    }

    public function test_running_the_seeder_again_keeps_customized_levels(): void
    {
        Role::findByName('Volunteer')->syncPermissions([]);
        Role::findByName('Staff')->delete();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertCount(0, Role::findByName('Volunteer')->permissions);
        $this->assertNull(Role::firstWhere('name', 'Staff'));
        $this->assertCount(count(Permission::cases()), Role::findByName(Role::ADMINISTRATOR)->permissions);
    }

    public function test_the_command_creates_an_administrator(): void
    {
        $this->artisan('app:create-administrator')
            ->expectsQuestion('Name', 'Tim')
            ->expectsQuestion('Username', 'Tim')
            ->expectsQuestion('Email (optional)', '')
            ->expectsQuestion('Password', 'a-long-password')
            ->expectsQuestion('Confirm password', 'a-long-password')
            ->assertSuccessful();

        $this->assertTrue(User::firstWhere('username', 'tim')->isAdministrator());
    }

    public function test_saving_a_permission_level_goes_back_to_the_list(): void
    {
        $this->actingAs($this->userWithRole(Role::ADMINISTRATOR));

        Livewire::test(EditRole::class, ['record' => Role::findByName('Staff')->id])
            ->call('save')
            ->assertRedirect('/permission-levels');

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'Pickup helper'])
            ->call('create')
            ->assertRedirect('/permission-levels');
    }
}
