<?php

use App\Livewire\StudentClinicRecords;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\SecurityEvent;
use App\Models\StudentAttendanceCorrectionHistory;
use App\Models\StudentClinicAttendance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

it('records separate actual time-in and time-out for an appointment visit', function () {
    $this->travelTo(new DateTimeImmutable('2026-12-09T02:00:00+00:00'));
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $identity = PatientIdentity::factory()->for($patient)->create([
        'identity_type' => 'student',
        'identity_verified_at' => now(),
    ]);
    $appointment = Appointment::factory()->create([
        'patient_id' => $patient->id,
        'scheduled_at' => '2026-12-09 10:00:00',
        'status' => 'scheduled',
    ]);

    $component = Livewire::actingAs($staff)->test(StudentClinicRecords::class, ['patient' => $patient])
        ->call('openAttendanceForm')
        ->set('attendanceVisitType', StudentClinicAttendance::VISIT_APPOINTMENT)
        ->set('attendanceAppointmentId', $appointment->id)
        ->call('timeInStudent')
        ->assertHasNoErrors();

    $attendance = StudentClinicAttendance::query()->sole();
    expect($attendance->visit_type)->toBe(StudentClinicAttendance::VISIT_APPOINTMENT)
        ->and($attendance->appointment_id)->toBe($appointment->id)
        ->and($attendance->time_in_by_user_id)->toBe($staff->id)
        ->and($attendance->appointment->scheduled_at->format('Y-m-d H:i:s'))->toBe('2026-12-09 10:00:00');

    $component->call('timeOutStudent')->assertHasNoErrors();
    expect($attendance->fresh()->time_out_at)->not->toBeNull()
        ->and($attendance->fresh()->time_out_by_user_id)->toBe($staff->id);
});

it('distinguishes walk-in attendance and preserves login activity separately', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    PatientIdentity::factory()->for($patient)->create([
        'identity_type' => 'student',
        'identity_verified_at' => now(),
    ]);
    SecurityEvent::query()->create([
        'event_type' => SecurityEvent::LOGIN_SUCCEEDED,
        'actor_user_id' => $staff->id,
        'occurred_at' => now(),
    ]);

    Livewire::actingAs($staff)->test(StudentClinicRecords::class, ['patient' => $patient])
        ->call('openAttendanceForm')
        ->set('attendanceVisitType', StudentClinicAttendance::VISIT_WALK_IN)
        ->set('attendanceAppointmentId', null)
        ->call('timeInStudent')
        ->assertHasNoErrors();

    $attendance = StudentClinicAttendance::query()->sole();
    expect($attendance->visit_type)->toBe(StudentClinicAttendance::VISIT_WALK_IN)
        ->and($attendance->appointment_id)->toBeNull();

    expect(SecurityEvent::query()->where('event_type', SecurityEvent::LOGIN_SUCCEEDED)->count())->toBe(1)
        ->and(SecurityEvent::query()->whereIn('event_type', [
            SecurityEvent::SESSION_TIMED_OUT,
            SecurityEvent::LOGGED_OUT,
        ])->count())->toBe(0);
});

it('preserves original timestamps and every staff correction in append-only history', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    PatientIdentity::factory()->for($patient)->create([
        'identity_type' => 'student',
        'identity_verified_at' => now(),
    ]);
    $attendance = StudentClinicAttendance::factory()->create([
        'patient_id' => $patient->id,
        'visit_type' => StudentClinicAttendance::VISIT_WALK_IN,
        'time_in_at' => '2026-12-09 09:00:00',
        'time_out_at' => '2026-12-09 10:00:00',
    ]);

    $component = Livewire::actingAs($staff)->test(StudentClinicRecords::class, ['patient' => $patient])
        ->call('openAttendanceCorrection', $attendance->id)
        ->set('correctionTimeIn', '2026-12-09T09:05')
        ->set('correctionTimeOut', '2026-12-09T10:10')
        ->set('correctionReason', 'Student arrival was recorded five minutes late.')
        ->call('saveAttendanceCorrection')
        ->assertHasNoErrors();

    $component
        ->call('openAttendanceCorrection', $attendance->id)
        ->set('correctionTimeIn', '2026-12-09T09:03')
        ->set('correctionTimeOut', '2026-12-09T10:15')
        ->set('correctionReason', 'Verified against the signed attendance sheet.')
        ->call('saveAttendanceCorrection')
        ->assertHasNoErrors();

    expect($attendance->fresh())
        ->time_in_at->format('Y-m-d H:i:s')->toBe('2026-12-09 09:00:00')
        ->time_out_at->format('Y-m-d H:i:s')->toBe('2026-12-09 10:00:00')
        ->time_in_corrected_at->format('Y-m-d H:i:s')->toBe('2026-12-09 09:03:00')
        ->time_out_corrected_at->format('Y-m-d H:i:s')->toBe('2026-12-09 10:15:00')
        ->correction_reason->toBe('Verified against the signed attendance sheet.')
        ->corrected_by_user_id->toBe($staff->id);

    $corrections = StudentAttendanceCorrectionHistory::query()
        ->where('student_clinic_attendance_id', $attendance->id)
        ->orderBy('id')
        ->get();

    expect($corrections)->toHaveCount(2)
        ->and($corrections[0]->time_in_before->format('H:i'))->toBe('09:00')
        ->and($corrections[0]->time_in_after->format('H:i'))->toBe('09:05')
        ->and($corrections[0]->reason)->toBe('Student arrival was recorded five minutes late.')
        ->and($corrections[1]->time_in_before->format('H:i'))->toBe('09:05')
        ->and($corrections[1]->time_in_after->format('H:i'))->toBe('09:03')
        ->and($corrections[1]->reason)->toBe('Verified against the signed attendance sheet.');
});

it('backfills existing timestamp corrections into the immutable correction history', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $patient = Patient::factory()->create();
    $attendance = StudentClinicAttendance::factory()->create([
        'patient_id' => $patient->id,
        'visit_type' => StudentClinicAttendance::VISIT_WALK_IN,
        'time_in_at' => '2026-12-09 09:00:00',
        'time_out_at' => '2026-12-09 10:00:00',
    ]);

    DB::table('student_clinic_attendances')
        ->where('id', $attendance->id)
        ->update([
            'time_in_corrected_at' => '2026-12-09 09:05:00',
            'time_out_corrected_at' => '2026-12-09 10:10:00',
            'correction_reason' => 'Imported correction.',
            'corrected_by_user_id' => $staff->id,
            'corrected_at' => '2026-12-09 10:15:00',
        ]);
    Schema::drop('student_attendance_correction_histories');

    $migration = require database_path('migrations/2026_12_09_071300_create_student_attendance_correction_histories_table.php');
    $migration->up();

    $history = StudentAttendanceCorrectionHistory::query()->sole();
    expect($history->student_clinic_attendance_id)->toBe($attendance->id)
        ->and($history->time_in_before->format('H:i'))->toBe('09:00')
        ->and($history->time_out_before->format('H:i'))->toBe('10:00')
        ->and($history->time_in_after->format('H:i'))->toBe('09:05')
        ->and($history->time_out_after->format('H:i'))->toBe('10:10')
        ->and($history->reason)->toBe('Imported correction.')
        ->and($history->corrected_by_user_id)->toBe($staff->id);
});
