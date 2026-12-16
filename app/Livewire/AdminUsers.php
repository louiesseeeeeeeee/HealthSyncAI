<?php

namespace App\Livewire;

use App\Models\ProfileChangeRequest;
use App\Models\SecurityEvent;
use App\Models\StudentProfile;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Notifications\AccountProfileChangeDecisionNotification;
use App\Services\SecurityEventRecorder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class AdminUsers extends Component
{
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $statusFilter = '';

    public ?int $editingUserId = null;

    public string $firstName = '';

    public string $middleName = '';

    public string $lastName = '';

    public string $email = '';

    public string $schoolId = '';

    public string $yearLevel = '';

    #[Locked]
    public string $role = User::ROLE_CLINIC_STAFF;

    public function boot(): void
    {
        Gate::authorize('viewAny', User::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function editUser(int $userId): void
    {
        $user = User::query()
            ->with('studentProfile')
            ->findOrFail($userId);
        Gate::authorize('update', $user);
        $this->editingUserId = $user->id;
        $this->firstName = $user->first_name ?? '';
        $this->middleName = $user->middle_name ?? '';
        $this->lastName = $user->last_name ?? '';
        $this->email = $user->email;
        $this->schoolId = $user->studentProfile?->school_id ?? '';
        $this->yearLevel = $user->studentProfile?->year_level ?? '';
        $this->role = $user->role;
    }

    public function saveUser(SecurityEventRecorder $events): void
    {
        $user = User::query()
            ->with('studentProfile')
            ->findOrFail($this->editingUserId);
        Gate::authorize('update', $user);
        $studentProfile = $user->studentProfile;
        $validated = $this->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'schoolId' => $user->isStudent()
                ? ['required', 'string', 'max:100', Rule::unique('student_profiles', 'school_id')->ignore($studentProfile?->id)]
                : ['nullable', 'string', 'max:100'],
            'yearLevel' => $user->isStudent()
                ? ['required', Rule::in(User::STUDENT_YEAR_LEVELS)]
                : ['nullable', 'string', 'max:100'],
        ]);
        $attributes = [
            'first_name' => $validated['firstName'],
            'middle_name' => $validated['middleName'] ?: null,
            'last_name' => $validated['lastName'],
            'name' => trim($validated['firstName'].' '.($validated['middleName'] ?? '').' '.$validated['lastName']),
            'email' => $validated['email'],
            'email_verified_at' => $validated['email'] !== $user->email ? null : $user->email_verified_at,
            'role' => $user->role,
        ];
        DB::transaction(function () use ($user, $studentProfile, $attributes, $validated, $events): void {
            $user->forceFill($attributes)->save();

            if ($user->isStudent()) {
                $identityChanged = $studentProfile?->school_id !== $validated['schoolId'];
                $profileAttributes = [
                    'user_id' => $user->id,
                    'school_id' => $validated['schoolId'],
                    'first_name' => $validated['firstName'],
                    'middle_name' => $validated['middleName'] ?: null,
                    'last_name' => $validated['lastName'],
                    'year_level' => $validated['yearLevel'],
                ];

                if ($identityChanged) {
                    $profileAttributes['verification_status'] = StudentProfile::VERIFICATION_PENDING;
                    $profileAttributes['verified_at'] = null;
                    $profileAttributes['verified_by_user_id'] = null;
                    $profileAttributes['verification_source'] = null;
                    $profileAttributes['verification_note'] = null;
                }

                StudentProfile::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    $profileAttributes,
                );

                if ($identityChanged && $user->approval_status === User::APPROVAL_APPROVED) {
                    $user->forceFill([
                        'approval_status' => User::APPROVAL_PENDING,
                        'is_active' => false,
                    ])->save();
                }
            }

            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'super_admin'],
            );
        });

        session()->flash('status', 'Account details were updated.');
        $this->cancelEdit();
    }

    public function approveProfileChange(int $requestId, SecurityEventRecorder $events): void
    {
        $changeRequest = ProfileChangeRequest::query()
            ->where('status', ProfileChangeRequest::STATUS_PENDING)
            ->findOrFail($requestId);
        Gate::authorize('update', $changeRequest->user);
        $validator = Validator::make($changeRequest->changes, [
            'first_name' => ['sometimes', 'required', 'string', 'max:100'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($changeRequest->user_id),
            ],
        ]);

        if ($validator->fails()) {
            $this->addError('profileChange', 'This request is no longer valid. Reject it and ask the user to submit updated profile information.');

            return;
        }

        $changes = $validator->validated();

        DB::transaction(function () use ($changeRequest, $changes, $events): void {
            $changeRequest = ProfileChangeRequest::query()
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->findOrFail($changeRequest->id);
            $user = User::query()->findOrFail($changeRequest->user_id);
            Gate::authorize('update', $user);
            $attributes = array_replace([
                'first_name' => $user->first_name,
                'middle_name' => $user->middle_name,
                'last_name' => $user->last_name,
            ], $changes);
            $profile = [
                ...$changes,
                'name' => trim(implode(' ', array_filter([
                    $attributes['first_name'],
                    $attributes['middle_name'],
                    $attributes['last_name'],
                ], fn (?string $value): bool => filled($value)))),
            ];

            if (array_key_exists('email', $changes) && $changes['email'] !== $user->email) {
                $profile['email_verified_at'] = null;
            }

            $user->forceFill($profile)->save();

            if ($user->isStudent() && $user->studentProfile !== null) {
                $user->studentProfile->forceFill(array_intersect_key($attributes, array_flip([
                    'first_name',
                    'middle_name',
                    'last_name',
                ])))->save();
            }

            $changeRequest->forceFill([
                'status' => ProfileChangeRequest::STATUS_APPROVED,
                'reviewed_by_user_id' => $this->getCurrentUser()->id,
                'reviewed_at' => now(),
                'review_note' => null,
            ])->save();
            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'super_admin'],
            );
        });

        $changeRequest->user->notify(new AccountProfileChangeDecisionNotification(
            'approved',
            'Your profile change request was approved and your updated information is now active.',
        ));
        session()->flash('status', 'Profile changes approved and the user has been notified.');
    }

    public function rejectProfileChange(int $requestId, SecurityEventRecorder $events): void
    {
        $changeRequest = ProfileChangeRequest::query()
            ->where('status', ProfileChangeRequest::STATUS_PENDING)
            ->findOrFail($requestId);
        Gate::authorize('update', $changeRequest->user);
        DB::transaction(function () use ($changeRequest, $events): void {
            $changeRequest = ProfileChangeRequest::query()
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->findOrFail($changeRequest->id);
            Gate::authorize('update', $changeRequest->user);
            $changeRequest->forceFill([
                'status' => ProfileChangeRequest::STATUS_REJECTED,
                'reviewed_by_user_id' => $this->getCurrentUser()->id,
                'reviewed_at' => now(),
            ])->save();
            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: $this->getCurrentUser(),
                target: $changeRequest->user,
                metadata: ['source' => 'super_admin'],
            );
        });

        $changeRequest->user->notify(new AccountProfileChangeDecisionNotification(
            'rejected',
            'Your profile change request was not approved. Your current profile information remains unchanged.',
        ));
        session()->flash('status', 'Profile changes rejected and the user has been notified.');
    }

    public function acceptApplication(int $userId, SecurityEventRecorder $events): void
    {
        $user = DB::transaction(function () use ($userId, $events): User {
            $user = User::query()
                ->with('studentProfile')
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);
            Gate::authorize('update', $user);
            abort_if($user->isStudent() && ! $user->studentProfile?->isVerified(), 422);

            $user->forceFill([
                'approval_status' => User::APPROVAL_APPROVED,
                'is_active' => true,
            ])->save();
            $events->record(
                SecurityEvent::APPLICATION_APPROVED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'super_admin'],
            );

            return $user;
        });

        $user->notify(new AccountDecisionNotification(
            'accepted',
            'Your HealthSyncAI application was accepted. Your approved workspace is now available.',
            role: $user->roleLabel(),
        ));
        session()->flash('status', 'Application accepted and applicant notified.');
    }

    public function rejectApplication(int $userId, SecurityEventRecorder $events): void
    {
        $user = DB::transaction(function () use ($userId, $events): User {
            $user = User::query()
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);
            Gate::authorize('update', $user);
            $user->forceFill([
                'approval_status' => User::APPROVAL_REJECTED,
                'is_active' => false,
            ])->save();
            $events->record(
                SecurityEvent::APPLICATION_REJECTED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'super_admin'],
            );

            return $user;
        });

        $user->notify(new AccountDecisionNotification(
            'rejected',
            'Your HealthSyncAI application was not accepted. Contact the clinic administrator if you believe this decision was made in error.',
            role: $user->roleLabel(),
        ));
        session()->flash('status', 'Application rejected and applicant notified.');
    }

    public function verifyStudentSchoolId(int $userId, SecurityEventRecorder $events): void
    {
        DB::transaction(function () use ($userId, $events): void {
            $user = User::query()
                ->where('role', User::ROLE_STUDENT)
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);
            Gate::authorize('update', $user);
            $profile = StudentProfile::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless(filled($profile->school_id), 422);

            $profile->forceFill([
                'verification_status' => StudentProfile::VERIFICATION_VERIFIED,
                'verified_at' => now(),
                'verified_by_user_id' => $this->getCurrentUser()->id,
                'verification_source' => 'super_admin',
                'verification_note' => null,
            ])->save();
            $events->record(
                SecurityEvent::STUDENT_ID_REVIEWED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'super_admin'],
            );
        });
        session()->flash('status', 'School ID review recorded. You can now approve or reject the application.');
    }

    public function toggleAccount(int $userId, SecurityEventRecorder $events): void
    {
        $isActive = DB::transaction(function () use ($userId, $events): bool {
            $user = User::query()
                ->with('studentProfile')
                ->lockForUpdate()
                ->findOrFail($userId);
            Gate::authorize('update', $user);
            abort_unless(! $user->is($this->getCurrentUser()), 403);
            abort_unless($user->approval_status === User::APPROVAL_APPROVED, 422);
            abort_if($user->isStudent() && ! $user->is_active && ! $user->studentProfile?->isVerified(), 422);

            $isActive = ! $user->is_active;
            $user->forceFill(['is_active' => $isActive])->save();
            $events->record(
                $isActive ? SecurityEvent::ACCOUNT_ACTIVATED : SecurityEvent::ACCOUNT_DEACTIVATED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['is_active' => $isActive],
            );

            return $isActive;
        });
        session()->flash('status', $isActive ? 'Account activated and recorded.' : 'Account deactivated and recorded.');
    }

    public function cancelEdit(): void
    {
        $this->reset(
            'editingUserId',
            'firstName',
            'middleName',
            'lastName',
            'email',
            'schoolId',
            'yearLevel',
        );
        $this->role = User::ROLE_CLINIC_STAFF;
        $this->resetValidation();
    }

    public function render(): View
    {
        $search = '%'.$this->search.'%';

        return view('livewire.admin-users', [
            'pendingProfileChanges' => ProfileChangeRequest::query()
                ->with('user:id,name,email')
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->orderBy('submitted_at')
                ->paginate(10, pageName: 'profileChangesPage'),
            'accounts' => User::query()
                ->with('studentProfile.verifiedBy:id,name')
                ->when($this->roleFilter !== '', fn ($query) => $query->where('role', $this->roleFilter))
                ->when($this->statusFilter !== '', function ($query) {
                    if ($this->statusFilter === 'inactive') {
                        $query->where('is_active', false);
                    } else {
                        $query->where('approval_status', $this->statusFilter);
                    }
                })
                ->when($this->search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', $search)
                        ->orWhere('email', 'like', $search);
                }))
                ->orderByRaw("CASE WHEN approval_status = 'pending' THEN 0 ELSE 1 END")
                ->orderBy('name')
                ->paginate(15),
            'activeUsers' => User::query()
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->where('last_seen_at', '>=', now()->subMinutes(2))
                ->orderByDesc('last_seen_at')
                ->get(['id', 'name', 'role', 'last_seen_at']),
            'pendingCount' => User::query()
                ->where('approval_status', User::APPROVAL_PENDING)
                ->count(),
            'managedRoles' => User::query()->distinct()->orderBy('role')->pluck('role'),
            'clinicStaffCount' => User::query()->where('role', User::ROLE_CLINIC_STAFF)->count(),
            'inactiveClinicStaffCount' => User::query()
                ->where('role', User::ROLE_CLINIC_STAFF)
                ->where('is_active', false)
                ->count(),
            'adminCount' => User::query()->where('role', User::ROLE_ADMIN)->count(),
            'studentCount' => User::query()->where('role', User::ROLE_STUDENT)->count(),
        ]);
    }

    private function getCurrentUser(): User
    {
        return auth()->user();
    }

    public function deleteAccount(int $userId): void
    {
        if ($userId === auth()->id()) {
            return;
        }

        \App\Models\User::whereKey($userId)->delete();
        session()->flash('status', 'Account deleted.');
    }
}
