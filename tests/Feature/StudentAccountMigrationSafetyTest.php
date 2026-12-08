<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

it('keeps student roles and identity values when historical migrations are invoked', function () {
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
        'school_id' => 'SYNTH-SCHOOL-100',
        'year_level' => 'Third',
        'school_id_verified_at' => '2026-12-01 10:00:00',
    ]);

    $legacyMigration = require database_path('migrations/2026_11_20_151449_remove_student_account_fields_from_users_table.php');
    $restoreMigration = require database_path('migrations/2026_12_08_085807_restore_student_practice_account_fields.php');

    $legacyMigration->up();
    $restoreMigration->up();

    expect($student->fresh()->role)->toBe(User::ROLE_STUDENT)
        ->and($student->fresh()->approval_status)->toBe(User::APPROVAL_APPROVED)
        ->and($student->fresh()->is_active)->toBeTrue()
        ->and($student->fresh()->school_id)->toBe('SYNTH-SCHOOL-100')
        ->and($student->fresh()->year_level)->toBe('Third');

    expect(fn () => $legacyMigration->down())
        ->toThrow(LogicException::class);
    expect($student->fresh()->role)->toBe(User::ROLE_STUDENT);
});

it('stops safely when previously managed student identity columns are missing', function () {
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);

    Schema::table('users', function (Blueprint $table): void {
        $table->dropUnique(['school_id']);
        $table->dropColumn(['school_id', 'year_level', 'school_id_verified_at']);
    });

    $restoreMigration = require database_path('migrations/2026_12_08_085807_restore_student_practice_account_fields.php');
    $guardMigration = require database_path('migrations/2026_12_08_144506_guard_student_account_identity_columns.php');

    expect(fn () => $restoreMigration->up())
        ->toThrow(LogicException::class, 'authorized authoritative source');
    expect(fn () => $guardMigration->up())
        ->toThrow(LogicException::class, 'Recover data from an authorized authoritative source');
    expect($student->fresh()->role)->toBe(User::ROLE_STUDENT)
        ->and(Schema::hasColumn('users', 'school_id'))->toBeFalse();
});
