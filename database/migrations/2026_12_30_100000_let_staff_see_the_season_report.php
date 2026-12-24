<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * New sites get this from RolesAndPermissionsSeeder. That never changes a level that already
 * exists, so sites that are running get it here, unless they made changes to the level themselves.
 */
return new class extends Migration
{
    private const BEFORE = [
        'bags.mark-ready', 'donations.receive', 'households.manage', 'households.view', 'locations.manage', 'locations.view',
        'pickup.run', 'program-years.view', 'tags.print', 'tags.view', 'waiting-room-display.view', 'warehouse-display.view',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $staff = Role::query()->where('name', 'Staff')->first();

        // On a new site there are no levels yet.
        if ($staff?->permissions->pluck('name')->sort()->values()->all() === self::BEFORE) {
            $staff->givePermissionTo(Permission::findOrCreate('season-report.view'));
        }
    }

    /** By now someone may have chosen it themselves, so it stays. */
    public function down(): void
    {
        //
    }
};
