<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $restoreMigrationApplied = DB::table('migrations')
            ->where('migration', '2026_12_08_085807_restore_student_practice_account_fields')
            ->exists();

        if (! $restoreMigrationApplied) {
            return;
        }

        $missingColumns = array_values(array_filter(
            ['school_id', 'year_level', 'school_id_verified_at', 'school_id_verified_by_user_id'],
            static fn (string $column): bool => ! Schema::hasColumn('users', $column),
        ));

        if ($missingColumns !== []) {
            throw new LogicException(
                'Student identity columns are missing after the restore migration. Recover data from an authorized authoritative source before continuing.',
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration only verifies schema safety and has no reversible changes.
    }
};
