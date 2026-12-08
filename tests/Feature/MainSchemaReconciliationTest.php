<?php

use App\Models\Appointment;
use App\Models\StudentMedicalScheduleReservation;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\AppointmentAvailability;
use App\Support\ClinicTime;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function useSyntheticMainSchema(): Closure
{
    $previousDefault = config('database.default');
    $connectionName = 'synthetic_main_schema';

    config([
        "database.connections.{$connectionName}" => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ],
        'database.default' => $connectionName,
    ]);
    DB::purge($connectionName);
    DB::connection()->unprepared(file_get_contents(base_path('tests/Fixtures/main-production-schema.sql')));

    return static function () use ($previousDefault, $connectionName): void {
        config(['database.default' => $previousDefault]);
        DB::purge($connectionName);
    };
}

it('preserves production-shaped student and security-event records while adding compatible columns', function () {
    $restoreConnection = useSyntheticMainSchema();

    try {
        $removeStudentFieldsMigration = require database_path('migrations/2026_11_20_151449_remove_student_account_fields_from_users_table.php');
        $restoreStudentMigration = require database_path('migrations/2026_12_08_085807_restore_student_practice_account_fields.php');
        $studentGuardMigration = require database_path('migrations/2026_12_08_144506_guard_student_account_identity_columns.php');
        $createSecurityEventsMigration = require database_path('migrations/2026_12_08_091720_create_security_events_table.php');
        $studentProfileMigration = require database_path('migrations/2026_12_08_152044_reconcile_01_student_profile_schema.php');
        $schedulingMigration = require database_path('migrations/2026_12_08_152045_reconcile_02_scheduling_schema.php');
        $securityCompatibilityMigration = require database_path('migrations/2026_12_08_152046_reconcile_03_security_event_schema.php');
        $legacyIdentityMigration = require database_path('migrations/2026_12_08_152734_preserve_legacy_student_identity_in_profiles.php');

        $removeStudentFieldsMigration->up();
        $restoreStudentMigration->up();
        $studentGuardMigration->up();
        $createSecurityEventsMigration->up();
        $studentProfileMigration->up();
        $schedulingMigration->up();
        $securityCompatibilityMigration->up();
        $legacyIdentityMigration->up();

        expect(Schema::hasColumn('users', 'school_id'))->toBeFalse()
            ->and(Schema::hasColumn('users', 'year_level'))->toBeFalse()
            ->and(Schema::hasColumn('student_profiles', 'school_id'))->toBeTrue()
            ->and(Schema::hasColumn('student_profiles', 'school_id_verified_at'))->toBeFalse()
            ->and(Schema::hasColumn('student_profiles', 'school_id_verified_by_user_id'))->toBeFalse()
            ->and(Schema::hasColumn('student_profiles', 'deactivation_reason'))->toBeFalse()
            ->and(Schema::hasColumn('clinic_providers', 'user_id'))->toBeFalse()
            ->and(Schema::hasColumn('provider_schedules', 'day_of_week'))->toBeFalse()
            ->and(Schema::hasColumn('provider_schedules', 'is_active'))->toBeFalse()
            ->and(Schema::hasColumn('student_medical_schedule_reservations', 'clinic_provider_id'))->toBeTrue()
            ->and(Schema::hasColumn('student_medical_schedule_reservations', 'student_medical_import_batch_id'))->toBeTrue()
            ->and(Schema::hasColumn('student_medical_schedule_reservations', 'assigned_by_user_id'))->toBeTrue()
            ->and(Schema::hasColumn('security_events', 'subject_fingerprint'))->toBeTrue()
            ->and(Schema::hasColumn('security_events', 'occurred_at'))->toBeTrue();

        expect(DB::table('student_profiles')->where('id', 10)->value('school_id'))->toBe('SYNTH-VERIFIED-001')
            ->and(DB::table('student_profiles')->where('id', 10)->value('verification_status'))->toBe('verified')
            ->and(DB::table('student_profiles')->where('id', 10)->value('verified_by_user_id'))->toBe(3)
            ->and(DB::table('student_profiles')->where('id', 11)->value('user_id'))->toBeNull()
            ->and(DB::table('student_profiles')->where('id', 11)->value('verified_at'))->toBe('2026-12-03 09:00:00')
            ->and(DB::table('security_events')->where('id', 21)->value('ip_fingerprint'))
            ->toBe(str_repeat('a', 64))
            ->and(DB::table('security_events')->where('id', 21)->value('identifier_fingerprint'))
            ->toBe(str_repeat('b', 64))
            ->and(DB::table('security_events')->where('id', 21)->value('occurred_at'))
            ->toBe('2026-12-03 10:00:00');

        $reservation = StudentMedicalScheduleReservation::query()->findOrFail(51);
        expect($reservation->studentProfile->school_id)->toBe('SYNTH-VERIFIED-001')
            ->and($reservation->clinicProvider->created_by_user_id)->toBe(3)
            ->and($reservation->assignedBy->id)->toBe(3)
            ->and($reservation->importBatch->id)->toBe(61);

        expect(fn () => $studentProfileMigration->down())
            ->toThrow(LogicException::class);
        expect(fn () => $securityCompatibilityMigration->down())
            ->toThrow(LogicException::class);
        expect(DB::table('student_profiles')->count())->toBe(2);
        expect(DB::table('security_events')->count())->toBe(1);
    } finally {
        $restoreConnection();
    }
});

it('respects active provider hours, lunch closure, and student reservation capacity', function () {
    $restoreConnection = useSyntheticMainSchema();

    try {
        $this->travelTo(new DateTimeImmutable('2026-12-06T23:00:00+00:00'));

        $dutyStatusMigration = require database_path('migrations/2026_12_08_222851_add_duty_status_to_clinic_providers_table.php');
        $dutyStatusMigration->up();
        DB::table('clinic_providers')->whereIn('id', [31, 32])->update(['duty_status' => 'on_duty']);

        $service = app(AppointmentAvailability::class);
        expect($service->isAvailable(ClinicTime::parseAppointment('2026-12-07 09:00'), clinicProviderId: 31))->toBeTrue()
            ->and($service->isAvailable(ClinicTime::parseAppointment('2026-12-07 09:00'), clinicProviderId: 32))->toBeFalse()
            ->and($service->isAvailable(ClinicTime::parseAppointment('2026-12-07 10:00'), clinicProviderId: 32))->toBeTrue();
        $nineAm = collect($service->dailySlots('2026-12-07', clinicProviderId: 31))->firstWhere('time', '09:00');
        $noon = collect($service->dailySlots('2026-12-07', clinicProviderId: 31))->firstWhere('time', '12:00');

        expect($nineAm)->toMatchArray([
            'reserved' => 1,
            'capacity' => 4,
            'remaining' => 3,
            'available' => true,
        ])->and($noon['available'])->toBeFalse();

        Appointment::query()->insert([
            ['scheduled_at' => '2026-12-07 09:00:00', 'status' => 'scheduled'],
            ['scheduled_at' => '2026-12-07 09:00:00', 'status' => 'scheduled'],
            ['scheduled_at' => '2026-12-07 09:30:00', 'status' => 'scheduled'],
        ]);

        $fullNine = collect($service->dailySlots('2026-12-07', clinicProviderId: 31))->firstWhere('time', '09:30');
        expect($fullNine)->toMatchArray([
            'reserved' => 4,
            'capacity' => 4,
            'remaining' => 0,
            'available' => false,
        ]);

        DB::table('clinic_providers')->update(['is_active' => false]);
        expect(collect($service->availableSlots('2026-12-07', clinicProviderId: 31)))->toBeEmpty();
    } finally {
        $restoreConnection();
    }
});

it('copies legacy student identity without overwriting or linking an existing unlinked profile', function () {
    $restoreConnection = useSyntheticMainSchema();

    try {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('school_id')->nullable()->unique();
            $table->string('year_level')->nullable();
            $table->timestamp('school_id_verified_at')->nullable();
            $table->foreignId('school_id_verified_by_user_id')->nullable();
        });

        DB::table('users')->insert([
            [
                'id' => 4,
                'name' => 'Legacy Unlinked',
                'first_name' => 'Legacy',
                'middle_name' => null,
                'last_name' => 'Unlinked',
                'email' => 'legacy-unlinked@example.invalid',
                'password' => 'synthetic-hash',
                'role' => 'student',
                'approval_status' => 'approved',
                'is_active' => 1,
                'school_id' => 'SYNTH-UNLINKED-001',
                'year_level' => 'Second',
                'school_id_verified_at' => '2026-12-03 09:00:00',
                'school_id_verified_by_user_id' => 3,
            ],
            [
                'id' => 5,
                'name' => 'Legacy Migrated',
                'first_name' => 'Legacy',
                'middle_name' => 'A',
                'last_name' => 'Migrated',
                'email' => 'legacy-migrated@example.invalid',
                'password' => 'synthetic-hash',
                'role' => 'student',
                'approval_status' => 'approved',
                'is_active' => 1,
                'school_id' => 'SYNTH-LEGACY-001',
                'year_level' => 'Fourth',
                'school_id_verified_at' => '2026-12-04 09:00:00',
                'school_id_verified_by_user_id' => 3,
            ],
        ]);

        $migration = require database_path('migrations/2026_12_08_152734_preserve_legacy_student_identity_in_profiles.php');
        $migration->up();

        expect(DB::table('student_profiles')->where('user_id', 5)->first())
            ->school_id->toBe('SYNTH-LEGACY-001')
            ->year_level->toBe('Fourth')
            ->verification_status->toBe('verified')
            ->verified_at->toBe('2026-12-04 09:00:00')
            ->verified_by_user_id->toBe(3);
        expect(DB::table('student_profiles')->where('id', 11)->value('user_id'))->toBeNull()
            ->and(DB::table('users')->where('id', 4)->value('school_id'))->toBe('SYNTH-UNLINKED-001');
    } finally {
        $restoreConnection();
    }
});

it('keeps existing unlinked profiles unchanged when a new student account uses another school id', function () {
    $unlinked = StudentProfile::query()->create([
        'school_id' => 'SYNTH-PRESERVED-001',
        'first_name' => 'Existing',
        'last_name' => 'Student',
        'year_level' => 'Second',
        'verification_status' => StudentProfile::VERIFICATION_VERIFIED,
        'verified_at' => now(),
    ]);

    $user = User::factory()->create(['role' => User::ROLE_STUDENT]);

    expect($user->studentProfile)->toBeNull()
        ->and($unlinked->fresh()->user_id)->toBeNull()
        ->and($unlinked->fresh()->school_id)->toBe('SYNTH-PRESERVED-001')
        ->and($unlinked->fresh()->verified_at)->not->toBeNull();
});
