<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * What the software called a family is now called a household. Everything is renamed
 * in place, so no data is copied. The migrations before this one still use the old names.
 */
return new class extends Migration
{
    private const TABLES = [
        'families' => 'households',
        'family_print_run' => 'household_print_run',
    ];

    /** The tables that say which family something belongs to, by their new names. */
    private const TABLES_OF_A_HOUSEHOLD = [
        'children', 'gift_cards', 'household_members', 'household_print_run', 'notes', 'paper_forms',
    ];

    private const PROGRAM_YEAR_COLUMNS = [
        'last_family_number' => 'last_household_number',
        'families_per_appointment' => 'households_per_appointment',
    ];

    /** Permission levels point at these by id, so they keep their access. */
    private const PERMISSIONS = [
        'families.view' => 'households.view',
        'families.manage' => 'households.manage',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $old => $new) {
            Schema::rename($old, $new);
        }

        foreach (self::TABLES_OF_A_HOUSEHOLD as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->renameColumn('family_id', 'household_id'));
        }

        $this->renameProgramYearColumns(self::PROGRAM_YEAR_COLUMNS);
        $this->renameKeys(['families' => 'households', 'family' => 'household']);
        $this->renamePermissions(self::PERMISSIONS);
    }

    public function down(): void
    {
        $this->renamePermissions(array_flip(self::PERMISSIONS));
        // Not "household" alone, because household_members had that name all along.
        $this->renameKeys(['households' => 'families', 'household_id' => 'family_id', 'household_print_run' => 'family_print_run']);
        $this->renameProgramYearColumns(array_flip(self::PROGRAM_YEAR_COLUMNS));

        foreach (self::TABLES_OF_A_HOUSEHOLD as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->renameColumn('household_id', 'family_id'));
        }

        foreach (self::TABLES as $old => $new) {
            Schema::rename($new, $old);
        }
    }

    /** @param  array<string, string>  $names */
    private function renameProgramYearColumns(array $names): void
    {
        Schema::table('program_years', function (Blueprint $table) use ($names) {
            foreach ($names as $from => $to) {
                $table->renameColumn($from, $to);
            }
        });
    }

    /**
     * The database keeps the names of indexes and foreign keys when a table is renamed. Laravel
     * works those names out from the table and column, so later migrations need them to match.
     *
     * @param  array<string, string>  $words
     */
    private function renameKeys(array $words): void
    {
        foreach (['households', ...self::TABLES_OF_A_HOUSEHOLD] as $name) {
            foreach (Schema::getIndexes($name) as ['name' => $from]) {
                // SQLite renames the ones it made itself along with the table.
                if (! str_starts_with($from, 'sqlite_') && ($to = strtr($from, $words)) !== $from) {
                    Schema::table($name, fn (Blueprint $table) => $table->renameIndex($from, $to));
                }
            }

            // SQLite's foreign keys have no names, and it has no sequences.
            if (DB::getDriverName() !== 'pgsql') {
                continue;
            }

            foreach (Schema::getForeignKeys($name) as ['name' => $from]) {
                if (($to = strtr($from, $words)) !== $from) {
                    DB::statement("ALTER TABLE \"{$name}\" RENAME CONSTRAINT \"{$from}\" TO \"{$to}\"");
                }
            }
        }

        if (DB::getDriverName() === 'pgsql') {
            // The counter behind the id column.
            $from = Str::after(DB::scalar("SELECT pg_get_serial_sequence('households', 'id')"), '.');
            DB::statement("ALTER SEQUENCE \"{$from}\" RENAME TO \"".strtr($from, $words).'"');
        }
    }

    /** @param  array<string, string>  $names */
    private function renamePermissions(array $names): void
    {
        foreach ($names as $from => $to) {
            DB::table('permissions')->where('name', $from)->update(['name' => $to]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
