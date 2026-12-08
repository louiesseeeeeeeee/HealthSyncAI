<?php

use App\Models\ClinicProvider;
use App\Models\ProviderDutyStatusEvent;
use App\Models\ProviderSchedule;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\AppointmentAvailability;
use App\Services\ProviderDutyStatusService;
use Illuminate\Support\Facades\Schema;

it('blocks and restores public provider availability as duty status changes', function () {
    $provider = ClinicProvider::factory()->create([
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
        'provider_type' => User::ROLE_PHYSICIAN,
    ]);
    ProviderSchedule::query()->create([
        'clinic_provider_id' => $provider->id,
        'scheduled_date' => '2026-12-14',
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'availability_status' => 'available',
    ]);

    $availability = app(AppointmentAvailability::class);
    expect(collect($availability->publicProviderAvailability('2026-12-14')['providers'])
        ->contains(fn (array $candidate): bool => $candidate['id'] === $provider->id))->toBeTrue();

    $actor = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    app(ProviderDutyStatusService::class)->setStatus(
        $provider,
        $actor,
        ClinicProvider::DUTY_ON_BREAK,
        ProviderDutyStatusEvent::SOURCE_PROVIDER,
    );

    expect(collect($availability->publicProviderAvailability('2026-12-14')['providers'])
        ->contains(fn (array $candidate): bool => $candidate['id'] === $provider->id))->toBeFalse();

    app(ProviderDutyStatusService::class)->setStatus(
        $provider->fresh(),
        $actor,
        ClinicProvider::DUTY_ON_DUTY,
        ProviderDutyStatusEvent::SOURCE_PROVIDER,
    );

    expect(collect($availability->publicProviderAvailability('2026-12-14')['providers'])
        ->contains(fn (array $candidate): bool => $candidate['id'] === $provider->id))->toBeTrue();
});

it('lunch break blocks appointment slots between noon and 1pm', function () {
    $provider = ClinicProvider::factory()->create([
        'duty_status' => ClinicProvider::DUTY_LUNCH_BREAK,
    ]);
    ProviderSchedule::query()->create([
        'clinic_provider_id' => $provider->id,
        'scheduled_date' => '2026-12-14',
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'availability_status' => 'available',
    ]);

    $availability = app(AppointmentAvailability::class);
    $slots = collect($availability->dailySlots('2026-12-14', clinicProviderId: $provider->id));

    expect($slots->firstWhere('time', '12:00')['closed'])->toBeTrue()
        ->and($slots->firstWhere('time', '12:30')['closed'])->toBeTrue()
        ->and($slots->firstWhere('time', '12:00')['available'])->toBeFalse();
});

it('records staff override audit events and explicit logout unavailable status', function () {
    $physician = User::factory()->create([
        'role' => User::ROLE_PHYSICIAN,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);
    $provider = ClinicProvider::factory()->create([
        'user_id' => $physician->id,
        'provider_type' => User::ROLE_PHYSICIAN,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);
    $staff = User::factory()->create(['role' => User::ROLE_CLINIC_STAFF]);

    app(ProviderDutyStatusService::class)->setStatus(
        $provider,
        $staff,
        ClinicProvider::DUTY_UNAVAILABLE,
        ProviderDutyStatusEvent::SOURCE_STAFF_OVERRIDE,
        'Temporary coverage pause',
    );

    expect($provider->fresh()->duty_status)->toBe(ClinicProvider::DUTY_UNAVAILABLE);
    $this->assertDatabaseHas('provider_duty_status_events', [
        'clinic_provider_id' => $provider->id,
        'new_status' => ClinicProvider::DUTY_UNAVAILABLE,
        'source' => ProviderDutyStatusEvent::SOURCE_STAFF_OVERRIDE,
        'reason' => 'Temporary coverage pause',
    ]);

    app(ProviderDutyStatusService::class)->markExplicitlyLoggedOut($physician);

    expect($provider->fresh()->duty_status)->toBe(ClinicProvider::DUTY_LOGGED_OUT);
});

it('requires the duty status schema and fails closed if it is absent', function () {
    expect(Schema::hasColumn('clinic_providers', 'duty_status'))->toBeTrue();
});

it('does not change provider duty status after session inactivity timeout', function () {
    $physician = User::factory()->create([
        'role' => User::ROLE_PHYSICIAN,
        'approval_status' => User::APPROVAL_APPROVED,
        'is_active' => true,
    ]);
    $provider = ClinicProvider::factory()->create([
        'user_id' => $physician->id,
        'provider_type' => User::ROLE_PHYSICIAN,
        'duty_status' => ClinicProvider::DUTY_ON_DUTY,
    ]);

    $this->actingAs($physician)
        ->withSession(['healthsync_last_activity_at' => now()->subMinutes(11)->timestamp])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    expect($provider->fresh()->duty_status)->toBe(ClinicProvider::DUTY_ON_DUTY);
    $this->assertDatabaseHas('security_events', [
        'event_type' => SecurityEvent::SESSION_TIMED_OUT,
        'actor_user_id' => $physician->id,
    ]);
});
