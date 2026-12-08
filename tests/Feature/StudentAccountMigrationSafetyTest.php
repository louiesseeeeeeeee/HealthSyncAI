<?php

use App\Models\StudentProfile;
use App\Models\User;

it('keeps student identity and verification data on student profiles across historical migrations', function () {
    $reviewer = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);
    $profile = StudentProfile::query()->create([
        'user_id' => $student->id,
        'school_id' => 'SYNTH-SCHOOL-100',
        'first_name' => 'Synthetic',
        'last_name' => 'Student',
        'year_level' => 'Third',
        'verification_status' => StudentProfile::VERIFICATION_VERIFIED,
        'verified_at' => '2026-12-01 10:00:00',
        'verified_by_user_id' => $reviewer->id,
    ]);

    $historicalMigration = require database_path('migrations/2026_11_20_151449_remove_student_account_fields_from_users_table.php');
    $restoreMigration = require database_path('migrations/2026_12_08_085807_restore_student_practice_account_fields.php');
    $guardMigration = require database_path('migrations/2026_12_08_144506_guard_student_account_identity_columns.php');

    $historicalMigration->up();
    $restoreMigration->up();
    $guardMigration->up();

    expect($student->fresh())
        ->role->toBe(User::ROLE_STUDENT)
        ->approval_status->toBe(User::APPROVAL_APPROVED)
        ->is_active->toBeTrue();
    expect($profile->fresh())
        ->school_id->toBe('SYNTH-SCHOOL-100')
        ->year_level->toBe('Third')
        ->verification_status->toBe(StudentProfile::VERIFICATION_VERIFIED)
        ->verified_by_user_id->toBe($reviewer->id);
    expect($profile->fresh()->verified_at->format('Y-m-d H:i:s'))->toBe('2026-12-01 10:00:00');

    expect(fn () => $historicalMigration->down())
        ->toThrow(LogicException::class);
    expect($profile->fresh()->school_id)->toBe('SYNTH-SCHOOL-100');
});

it('does not auto-link an existing unlinked student profile to an account', function () {
    $profile = StudentProfile::query()->create([
        'school_id' => 'SYNTH-UNLINKED-100',
        'first_name' => 'Unlinked',
        'last_name' => 'Student',
        'year_level' => 'Fourth',
        'verification_status' => StudentProfile::VERIFICATION_VERIFIED,
        'verified_at' => '2026-12-02 10:00:00',
    ]);

    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);

    expect($student->fresh()->studentProfile)->toBeNull()
        ->and($profile->fresh()->user_id)->toBeNull()
        ->and($profile->fresh()->verified_at)->not->toBeNull()
        ->and($profile->fresh()->verification_status)->toBe(StudentProfile::VERIFICATION_VERIFIED);
});
