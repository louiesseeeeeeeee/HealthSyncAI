<?php

use App\Http\Controllers\PatientCheckInController;
use App\Http\Controllers\PatientQrCodeController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\StaffActivityExportController;
use App\Livewire\AdminUsers;
use App\Livewire\Appointments;
use App\Livewire\CheckIns;
use App\Livewire\MedicalRecords;
use App\Livewire\MedicalSupplies;
use App\Livewire\PatientIdentityTracker;
use App\Livewire\PatientProfile;
use App\Livewire\Patients;
use App\Livewire\PhysicianConsultations;
use App\Livewire\Prescriptions;
use App\Livewire\StaffActivity;
use App\Livewire\StudentClinicRecords;
use App\Livewire\StudentIdentityImport;
use App\Livewire\SuperAdmin\Accounts;
use App\Livewire\SuperAdmin\Dashboard;
use App\Livewire\SuperAdmin\SecurityCenter;
use App\Livewire\SuperAdmin\SystemMonitoring;
use App\Models\Appointment;
use App\Models\AppointmentRescheduleHistory;
use App\Models\CheckIn;
use App\Models\Patient;
use App\Models\PatientIdentity;
use App\Models\Prescription;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\WaitingTimePredictor;
use App\Support\ClinicTime;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::view('/login', 'auth.login')->name('login');
Route::get('/register', fn () => redirect()->route('login')->with(
    'status',
    'HealthSyncAI accounts can only be created by a Super Admin. Contact your Super Admin for access.',
))->name('register');
Route::get('/patient-check-in', [PatientCheckInController::class, 'showPublic'])
    ->name('patient-check-in');
Route::post('/patient-check-in', [PatientCheckInController::class, 'storePublic'])
    ->middleware('throttle:10,1')
    ->name('patient-check-in.store');
Route::get('/patient-appointments/availability', [PatientCheckInController::class, 'availableSlots'])
    ->middleware('throttle:30,1')
    ->name('patient-appointments.availability');
Route::get('/patient-visits/{checkIn}', [PatientCheckInController::class, 'status'])
    ->middleware('signed')
    ->name('patient-visits.status');
Route::get('/patient-appointments/{appointment}/manage', [PatientCheckInController::class, 'manageAppointment'])
    ->middleware('signed')
    ->name('patient-appointments.manage');
Route::get('/check-in/{patient}', [PatientCheckInController::class, 'show'])
    ->middleware('signed')
    ->name('check-ins.show');
Route::post('/check-in/{patient}', [PatientCheckInController::class, 'store'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('check-ins.store');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
])->group(function () {
    Route::get('/users/{user}/profile-photo', ProfilePhotoController::class)
        ->name('profile-photos.show');

    Route::get('/dashboard', function () {
        $user = request()->user();
        $recentActivity = collect();
        $providersNotScheduledToday = collect();

        if ($user->hasWorkspaceAccess() && $user->isSuperAdmin()) {
            return redirect()->route('super-admin.dashboard');
        }

        if ($user->hasWorkspaceAccess() && $user->isPhysician()) {
            return redirect()->route('physician.consultations');
        }

        if ($user->hasWorkspaceAccess()) {
            abort_unless($user->isClinicStaff() || $user->isAdmin(), 403);
        }

        $stats = [];
        $pendingCheckIns = collect();
        $todayQueue = collect();
        $recentReschedules = collect();

        if ($user->hasWorkspaceAccess() && ($user->isClinicStaff() || $user->isAdmin())) {
            $providersNotScheduledToday = User::query()
                ->whereIn('role', [User::ROLE_PHYSICIAN, User::ROLE_DENTIST])
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->whereDoesntHave('clinicProvider.schedules', fn ($schedules) => $schedules
                    ->whereDate('scheduled_date', ClinicTime::today()->toDateString())
                    ->where('availability_status', 'available'))
                ->orderBy('name')
                ->get(['id', 'name', 'role']);

            $clinicStats = [
                'Patients' => Patient::query()->count(),
                "Today's appointments" => ClinicTime::whereBusinessDate(Appointment::query(), 'scheduled_at')->count(),
                'Check-ins to review' => CheckIn::query()->where('status', 'pending')->count(),
                'Active prescriptions' => Prescription::query()->where('status', 'active')->count(),
            ];
            $stats = $user->isAdmin()
                ? [
                    'Patients in clinic records' => $clinicStats['Patients'],
                    "Today's appointments" => $clinicStats["Today's appointments"],
                    'Active queue entries' => ClinicTime::whereBusinessDate(
                        CheckIn::query()->whereIn('status', ['registered', 'in_consultation']),
                        'check_in_date',
                    )->count(),
                    'Student identities' => PatientIdentity::query()->where('identity_type', 'student')->count(),
                    'Verified student identities' => PatientIdentity::query()
                        ->where('identity_type', 'student')
                        ->whereNotNull('identity_verified_at')
                        ->count(),
                    'Employee identities' => PatientIdentity::query()->where('identity_type', 'employee')->count(),
                    'Verified employee identities' => PatientIdentity::query()
                        ->where('identity_type', 'employee')
                        ->whereNotNull('identity_verified_at')
                        ->count(),
                    'Clinic staff accounts' => User::query()->where('role', User::ROLE_CLINIC_STAFF)->count(),
                ]
                : $clinicStats;
            if ($user->isAdmin()) {
                $recentActivity = SecurityEvent::query()
                    ->forStaffActivity()
                    ->with('actor:id,name')
                    ->orderByDesc('occurred_at')
                    ->limit(8)
                    ->get();
            }

            if ($user->hasWorkspaceAccess() && ($user->isClinicStaff() || $user->isAdmin())) {
                $pendingCheckIns = CheckIn::query()
                    ->with('patient:id,patient_number,first_name,middle_name,last_name')
                    ->where('status', 'pending')
                    ->latest()
                    ->limit(4)
                    ->get();
                $todayQueue = ClinicTime::whereBusinessDate(
                    CheckIn::query()
                        ->with([
                            'patient:id,patient_number,first_name,middle_name,last_name',
                            'patient.identity',
                        ])
                        ->whereIn('status', ['registered', 'in_consultation']),
                    'check_in_date',
                )
                    ->orderBy('queue_number')
                    ->limit(5)
                    ->get();
                $recentReschedules = AppointmentRescheduleHistory::query()
                    ->with([
                        'appointment.patient:id,patient_number,first_name,middle_name,last_name',
                        'rescheduledBy:id,name',
                    ])
                    ->latest('created_at')
                    ->latest('id')
                    ->limit(5)
                    ->get();
            }
        }
        $estimatedQueueWait = 0;
        $waitingTimeModel = null;
        $waitPredictions = collect();

        if ($user->hasWorkspaceAccess() && ($user->isClinicStaff() || $user->isAdmin())) {
            $lastQueueEntry = ClinicTime::whereBusinessDate(
                CheckIn::query()->whereIn('status', ['registered', 'in_consultation']),
                'check_in_date',
            )
                ->orderByDesc('queue_number')
                ->first();
            $predictor = app(WaitingTimePredictor::class);
            $estimatedQueueWait = $lastQueueEntry === null
                ? 0
                : $predictor->estimateRemainingWait($lastQueueEntry)['wait_minutes'];
            $waitingTimeModel = $predictor->modelSummary();
            $waitPredictions = $todayQueue->filter(fn (CheckIn $checkIn): bool => $checkIn->status === 'registered')
                ->mapWithKeys(fn (CheckIn $checkIn): array => [
                    $checkIn->id => $predictor->estimateRemainingWait($checkIn),
                ]);
        }

        return view('dashboard', [
            'stats' => $stats,
            'providersNotScheduledToday' => $providersNotScheduledToday,
            'pendingCheckIns' => $pendingCheckIns,
            'todayQueue' => $todayQueue,
            'recentReschedules' => $recentReschedules,
            'estimatedQueueWait' => $estimatedQueueWait,
            'waitingTimeModel' => $waitingTimeModel,
            'waitPredictions' => $waitPredictions,
            'notifications' => $user->unreadNotifications()->latest()->limit(5)->get(),
            'recentActivity' => $recentActivity,
        ]);
    })->name('dashboard');

    Route::middleware('role:clinic_staff,admin')->group(function () {
        Route::get('/patients', Patients::class)->name('patients');
        Route::get('/patient-identities', PatientIdentityTracker::class)->name('patient-identities');
        Route::get('/patient-identities/import', StudentIdentityImport::class)->name('patient-identities.import');
        Route::get('/patients/{patient}', PatientProfile::class)->name('patients.show');
        Route::get('/patients/{patient}/student-clinic-records', StudentClinicRecords::class)->name('student-clinic-records');
        Route::get('/patients/{patient}/qr', PatientQrCodeController::class)->name('patients.qr');
        Route::get('/appointments', Appointments::class)->name('appointments');
        Route::get('/medical-records', MedicalRecords::class)->name('medical-records');
        Route::get('/medical-supplies', MedicalSupplies::class)->name('medical-supplies');
        Route::get('/prescriptions', Prescriptions::class)->name('prescriptions');
        Route::get('/activity', StaffActivity::class)->name('activity');
        Route::get('/activity/export', StaffActivityExportController::class)->name('activity.export');
        Route::get('/check-ins', CheckIns::class)->name('check-ins.index');
        Route::get('/patient-check-in/qr', [PatientQrCodeController::class, 'publicCheckIn'])
            ->name('patient-check-in.qr');
    });

    Route::get('/physician/consultations', PhysicianConsultations::class)
        ->middleware('role:physician,dentist')
        ->name('physician.consultations');

    Route::middleware('role:super_admin')
        ->prefix('super-admin')
        ->name('super-admin.')
        ->group(function (): void {
            Route::get('/', Dashboard::class)->name('dashboard');
            Route::get('/accounts', Accounts::class)->name('accounts');
            Route::get('/account-details', AdminUsers::class)->name('account-details');
            Route::get('/monitoring', SystemMonitoring::class)->name('monitoring');
            Route::get('/security', SecurityCenter::class)->name('security');
        });

});
