<?php

namespace App\Livewire;

use App\Models\ProfileChangeRequest;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Notifications\AccountProfileChangeDecisionNotification;
use App\Services\SecurityEventRecorder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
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
        abort_unless(auth()->user()?->hasWorkspaceAccess() && auth()->user()->isAdmin(), 403);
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
            ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
            ->findOrFail($userId);
        $this->editingUserId = $user->id;
        $this->firstName = $user->first_name ?? '';
        $this->middleName = $user->middle_name ?? '';
        $this->lastName = $user->last_name ?? '';
        $this->email = $user->email;
        $this->schoolId = $user->school_id ?? '';
        $this->yearLevel = $user->year_level ?? '';
        $this->role = $user->role;
    }

    public function saveUser(SecurityEventRecorder $events): void
    {
        $user = User::query()
            ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
            ->findOrFail($this->editingUserId);
        $validated = $this->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'schoolId' => $user->isStudent()
                ? ['required', 'string', 'max:100', Rule::unique('users', 'school_id')->ignore($user->id)]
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
        if ($user->isStudent()) {
            $attributes['school_id'] = $validated['schoolId'];
            $attributes['year_level'] = $validated['yearLevel'];

            if ($validated['schoolId'] !== $user->school_id) {
                $attributes['school_id_verified_at'] = null;
                $attributes['school_id_verified_by_user_id'] = null;
                if ($user->approval_status === User::APPROVAL_APPROVED) {
                    $attributes['approval_status'] = User::APPROVAL_PENDING;
                    $attributes['is_active'] = false;
                }
            }
        }

        DB::transaction(function () use ($user, $attributes, $events): void {
            $user->forceFill($attributes)->save();
            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'admin'],
            );
        });

        session()->flash('status', 'Account details were updated.');
        $this->cancelEdit();
    }

    public function approveProfileChange(int $requestId, SecurityEventRecorder $events): void
    {
        $changeRequest = ProfileChangeRequest::query()
            ->where('status', ProfileChangeRequest::STATUS_PENDING)
            ->whereHas('user', fn ($query) => $query->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT]))
            ->findOrFail($requestId);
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
                ->whereHas('user', fn ($query) => $query->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT]))
                ->lockForUpdate()
                ->findOrFail($changeRequest->id);
            $user = User::query()
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
                ->findOrFail($changeRequest->user_id);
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
                metadata: ['source' => 'admin'],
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
            ->whereHas('user', fn ($query) => $query->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT]))
            ->findOrFail($requestId);
        DB::transaction(function () use ($changeRequest, $events): void {
            $changeRequest = ProfileChangeRequest::query()
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->whereHas('user', fn ($query) => $query->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT]))
                ->lockForUpdate()
                ->findOrFail($changeRequest->id);
            $changeRequest->forceFill([
                'status' => ProfileChangeRequest::STATUS_REJECTED,
                'reviewed_by_user_id' => $this->getCurrentUser()->id,
                'reviewed_at' => now(),
            ])->save();
            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: $this->getCurrentUser(),
                target: $changeRequest->user,
                metadata: ['source' => 'admin'],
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
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);
            abort_if($user->isStudent() && $user->school_id_verified_at === null, 422);

            $user->forceFill([
                'approval_status' => User::APPROVAL_APPROVED,
                'is_active' => true,
            ])->save();
            $events->record(
                SecurityEvent::APPLICATION_APPROVED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'admin'],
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
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);
            $user->forceFill([
                'approval_status' => User::APPROVAL_REJECTED,
                'is_active' => false,
            ])->save();
            $events->record(
                SecurityEvent::APPLICATION_REJECTED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'admin'],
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
        $user = DB::transaction(function () use ($userId, $events): User {
            $user = User::query()
                ->where('role', User::ROLE_STUDENT)
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);
            abort_unless(filled($user->school_id), 422);

            $user->forceFill([
                'school_id_verified_at' => now(),
                'school_id_verified_by_user_id' => $this->getCurrentUser()->id,
            ])->save();
            $events->record(
                SecurityEvent::STUDENT_ID_REVIEWED,
                actor: $this->getCurrentUser(),
                target: $user,
                metadata: ['source' => 'admin'],
            );

            return $user;
        });
        session()->flash('status', 'School ID review recorded. You can now approve or reject the application.');
    }

    public function toggleAccount(int $userId, SecurityEventRecorder $events): void
    {
        $isActive = DB::transaction(function () use ($userId, $events): bool {
            $user = User::query()
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
                ->lockForUpdate()
                ->findOrFail($userId);
            abort_unless(! $user->is($this->getCurrentUser()), 403);
            abort_unless($user->approval_status === User::APPROVAL_APPROVED, 422);
            abort_if($user->isStudent() && ! $user->is_active && $user->school_id_verified_at === null, 422);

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
                ->whereHas('user', fn ($query) => $query->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT]))
                ->orderBy('submitted_at')
                ->paginate(10, pageName: 'profileChangesPage'),
            'accounts' => User::query()
                ->with('schoolIdVerifiedBy:id,name')
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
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
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->where('last_seen_at', '>=', now()->subMinutes(2))
                ->orderByDesc('last_seen_at')
                ->get(['id', 'name', 'role', 'last_seen_at']),
            'pendingCount' => User::query()
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_STUDENT])
                ->where('approval_status', User::APPROVAL_PENDING)
                ->count(),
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
}
