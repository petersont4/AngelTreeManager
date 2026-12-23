<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Models\Household;
use App\Models\Note;
use App\Models\ProgramYear;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Households used to be called families, also in the database. */
class HouseholdRenameTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_a_running_site_keeps_its_records_and_everyones_access(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $year = ProgramYear::factory()->create(['year' => 2027, 'households_per_appointment' => 7]);
        $year->makeCurrent();
        $household = Household::factory()->for($year)->create();
        $note = Note::factory()->for($household)->create();
        $helper = User::factory()->create()->assignRole(Role::findOrCreate('Door helper')->givePermissionTo(Permission::ViewHouseholds));

        $migration = require database_path('migrations/2026_12_26_300000_rename_families_to_households.php');
        $migration->down();

        $this->assertFalse(Schema::hasTable('households'));
        $this->assertSame($household->id, DB::table('families')->sole()->id);
        $this->assertSame($household->id, DB::table('notes')->sole()->family_id);
        $this->assertTrue(Schema::hasIndex('families', 'families_program_year_id_number_unique'));
        $this->assertTrue(DB::table('permissions')->where('name', 'families.view')->exists());

        $migration->up();

        $this->assertFalse(Schema::hasTable('families'));
        $this->assertEquals($household->fresh()->getAttributes(), (array) DB::table('households')->sole());
        $this->assertTrue($note->fresh()->household->is($household));
        $this->assertSame(7, $year->fresh()->households_per_appointment);
        $this->assertTrue(Schema::hasIndex('households', 'households_program_year_id_number_unique'));
        $this->assertTrue($helper->fresh()->can(Permission::ViewHouseholds->value));
        $this->assertFalse($helper->fresh()->can(Permission::ManageHouseholds->value));
        $this->actingAs($helper->fresh())->get("/households/{$household->id}")->assertOk();
    }
}
