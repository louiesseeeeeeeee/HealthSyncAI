<?php

use App\Livewire\StaffActivity;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use App\Support\ClinicTime;
use Livewire\Livewire;

it('limits staff activity views to the signed-in staff member and lets admins filter clinic staff', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $firstStaff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $secondStaff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $events = app(SecurityEventRecorder::class);
    $events->record(SecurityEvent::PATIENT_CREATED, actor: $firstStaff, subject: '1001', metadata: ['source' => 'patient_records']);
    $events->record(SecurityEvent::PRESCRIPTION_CREATED, actor: $secondStaff, subject: '2002', metadata: ['source' => 'prescriptions']);

    Livewire::actingAs($firstStaff)
        ->test(StaffActivity::class)
        ->assertSee('Patient Created')
        ->assertDontSee('Prescription Created')
        ->assertDontSee($secondStaff->name);

    Livewire::actingAs($admin)
        ->test(StaffActivity::class)
        ->assertSee($firstStaff->name)
        ->assertSee($secondStaff->name)
        ->set('userFilter', $secondStaff->id)
        ->call('applyFilters')
        ->assertSee('Prescription Created')
        ->assertDontSee('Patient Created');
});

it('streams a filtered CSV without patient details and records the export action', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create([
        'role' => User::ROLE_CLINIC_STAFF,
        'name' => '=HYPERLINK("https://example.invalid")',
    ]);
    app(SecurityEventRecorder::class)->record(
        SecurityEvent::PATIENT_CREATED,
        actor: $staff,
        subject: 'patient-record-123',
        metadata: ['source' => 'patient_records'],
    );
    $today = ClinicTime::today()->toDateString();

    $response = $this->actingAs($admin)->get(route('activity.export', [
        'from' => $today,
        'to' => $today,
    ]));

    $response->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->assertHeader('content-disposition');
    $csv = $response->streamedContent();

    expect($csv)
        ->toContain("'=HYPERLINK")
        ->toContain('Patient Created')
        ->toContain('patient_records')
        ->not->toContain('patient-record-123');
    expect(SecurityEvent::query()
        ->where('event_type', SecurityEvent::STAFF_ACTIVITY_EXPORT_REQUESTED)
        ->where('actor_user_id', $admin->id)
        ->exists())->toBeTrue();
});

it('filters staff activity and CSV exports by Manila calendar-day boundaries', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $events = app(SecurityEventRecorder::class);

    foreach ([
        ['2026-12-06T15:59:59+00:00', SecurityEvent::PATIENT_CREATED],
        ['2026-12-06T16:00:00+00:00', SecurityEvent::PRESCRIPTION_CREATED],
        ['2026-12-07T15:59:59+00:00', SecurityEvent::APPOINTMENT_CREATED],
        ['2026-12-07T16:00:00+00:00', SecurityEvent::PATIENT_UPDATED],
    ] as [$occurredAt, $eventType]) {
        $this->travelTo(new DateTimeImmutable($occurredAt));
        $events->record($eventType, actor: $staff);
    }

    $this->travelTo(new DateTimeImmutable('2026-12-07T04:00:00+00:00'));

    Livewire::actingAs($admin)
        ->test(StaffActivity::class)
        ->set('fromDate', '2026-12-07')
        ->set('toDate', '2026-12-07')
        ->call('applyFilters')
        ->assertSee('Prescription Created')
        ->assertSee('Appointment Created')
        ->assertDontSee('Patient Created')
        ->assertDontSee('Patient Updated');

    $csv = $this->actingAs($admin)
        ->get(route('activity.export', ['from' => '2026-12-07', 'to' => '2026-12-07']))
        ->streamedContent();

    expect($csv)
        ->toContain('Prescription Created')
        ->toContain('Appointment Created')
        ->not->toContain('Patient Created')
        ->not->toContain('Patient Updated');
});

it('prevents staff from exporting another staff member activity or using excessive date ranges', function () {
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $otherStaff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);
    $today = ClinicTime::today();

    $this->actingAs($staff)
        ->get(route('activity.export', [
            'from' => $today->toDateString(),
            'to' => $today->toDateString(),
            'user_id' => $otherStaff->id,
        ]))
        ->assertSessionHasErrors(['user_id']);

    $this->actingAs($staff)
        ->get(route('activity.export', [
            'from' => $today->copy()->subDays(91)->toDateString(),
            'to' => $today->toDateString(),
        ]))
        ->assertSessionHasErrors(['to']);
});
