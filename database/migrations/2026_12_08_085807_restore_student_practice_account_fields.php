<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const IDENTITY_COLUMNS = [
        'school_id',
        'year_level',
        'school_id_verified_at',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $identityFieldsPreviouslyManaged = DB::table('migrations')
            ->whereIn('migration', [
                '2026_11_17_104456_add_healthsync_access_fields_to_users_table',
                '2026_11_20_151449_remove_student_account_fields_from_users_table',
            ])
            ->exists();
        $missingColumns = array_values(array_filter(
            self::IDENTITY_COLUMNS,
            static fn (string $column): bool => ! Schema::hasColumn('users', $column),
        ));
        $missingVerifierColumn = ! Schema::hasColumn('users', 'school_id_verified_by_user_id');

        if ($identityFieldsPreviouslyManaged && $missingColumns !== []) {
            throw new LogicException(
                'Student identity columns are missing after a prior migration. Restore them from an authorized authoritative source before continuing.',
            );
        }

        if ($missingColumns === [] && ! $missingVerifierColumn) {
            return;
        }

        Schema::table('users', function (Blueprint $table) use ($missingColumns, $missingVerifierColumn): void {
            if (in_array('school_id', $missingColumns, true)) {
                $table->string('school_id')->nullable()->unique();
            }

            if (in_array('year_level', $missingColumns, true)) {
                $table->string('year_level')->nullable();
            }

            if (in_array('school_id_verified_at', $missingColumns, true)) {
                $table->timestamp('school_id_verified_at')->nullable();
            }

            if ($missingVerifierColumn) {
                $table->foreignId('school_id_verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Student identity and verification data must not be removed by rolling back this migration.');
    }
};
