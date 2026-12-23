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
    private const BEFORE = ['locations.view', 'program-years.view'];

    private const ADDED = ['bags.mark-ready', 'donations.receive'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $volunteer = Role::query()->where('name', 'Volunteer')->first();

        // On a new site there are no levels yet.
        if ($volunteer?->permissions->pluck('name')->sort()->values()->all() !== self::BEFORE) {
            return;
        }

        foreach (self::ADDED as $permission) {
            $volunteer->givePermissionTo(Permission::findOrCreate($permission));
        }
    }

    /** By now someone may have chosen these themselves, so they stay. */
    public function down(): void
    {
        //
    }
};
