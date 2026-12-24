<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Safe to run again on every deployment: it adds new permissions, but never
 * changes levels that the organization has customized.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value);
        }

        $isFirstRun = Role::query()->where('name', Role::ADMINISTRATOR)->doesntExist();

        Role::findOrCreate(Role::ADMINISTRATOR)->syncPermissions(Permission::cases());

        if ($isFirstRun) {
            Role::findOrCreate('Staff')->syncPermissions([
                Permission::ViewHouseholds,
                Permission::ManageHouseholds,
                Permission::ViewTags,
                Permission::PrintTags,
                Permission::ReceiveDonations,
                Permission::MarkBagsReady,
                Permission::RunPickup,
                Permission::ViewWarehouseDisplay,
                Permission::ViewWaitingRoomDisplay,
                Permission::ViewSeasonReport,
                Permission::ViewProgramYears,
                Permission::ViewLocations,
                Permission::ManageLocations,
            ]);

            Role::findOrCreate('Volunteer')->syncPermissions([
                Permission::ReceiveDonations,
                Permission::MarkBagsReady,
                Permission::ViewProgramYears,
                Permission::ViewLocations,
            ]);

            // For the accounts that shared screens are logged in with.
            Role::findOrCreate('Warehouse display')->syncPermissions([
                Permission::ViewWarehouseDisplay,
            ]);
            Role::findOrCreate('Waiting room display')->syncPermissions([
                Permission::ViewWaitingRoomDisplay,
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
