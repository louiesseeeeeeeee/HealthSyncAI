<?php

namespace App\Livewire\SuperAdmin;

use App\Actions\SuperAdmin\ProvisionAccount;
use App\Exceptions\ResendDeliveryException;
use App\Livewire\Concerns\AuthorizesSuperAdmin;
use App\Models\ProfileChangeRequest;
use App\Models\SecurityEvent;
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

class Accounts extends Component
{
    use AuthorizesSuperAdmin;
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $campusFilter = '';

    public ?int $editingUserId = null;

    public string $firstName = '';

    public string $middleName = '';

    public string $lastName = '';

    public string $email = '';

    public string $role = User::ROLE_CLINIC_STAFF;

    public string $campus = 'QC';

    public bool $showCreateReviewModal = false;

    public string $password = '';

    public string $passwordConfirmation = '';

    #[Locked]
    public string $editingRole = User::ROLE_CLINIC_STAFF;

    public string $editFirstName = '';

    public string $editMiddleName = '';

    public string $editLastName = '';

    public string $editEmail = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCampusFilter(): void
    {
        $this->resetPage();
    }
    public function openCreateReviewModal(): void
    {
        abort_if($this->role === User::ROLE_STUDENT, 422);

        $this->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(User::CREATABLE_ROLES)],
            'password' => ['required', 'string', \Illuminate\Validation\Rules\Password::default()],
            'passwordConfirmation' => ['required', 'same:password'],
        ]);

        $this->campus = $this->role === User::ROLE_SUPER_ADMIN ? 'ALL' : ($this->campus ?: 'QC');
        $this->showCreateReviewModal = true;
    }

    public function closeCreateReviewModal(): void
    {
        $this->showCreateReviewModal = false;
    }

    public function createAccount(ProvisionAccount $provisionAccount): void
    {
        abort_if($this->role === User::ROLE_STUDENT, 422);

        $provisionAccount->create(auth()->user(), [
            'first_name' => $this->firstName,
            'middle_name' => $this->middleName,
            'last_name' => $this->lastName,
            'email' => $this->email,
            'role' => $this->role,
            'campus' => $this->role === User::ROLE_SUPER_ADMIN ? 'ALL' : $this->campus,
            'password' => $this->password,
            'password_confirmation' => $this->passwordConfirmation,
        ]);

        $this->reset([
            'firstName',
            'middleName',
            'lastName',
            'email',
            'password',
            'passwordConfirmation',
        ]);
        $this->role = User::ROLE_CLINIC_STAFF;
        $this->campus = 'QC';
        $this->showCreateReviewModal = false;

        session()->flash('status', 'Personnel account created and activated immediately.');
    }

    public function editUser(int $userId): void
    {
        $user = User::query()
            ->where('role', '!=', User::ROLE_STUDENT)
            ->findOrFail($userId);

        Gate::authorize('update', $user);

        $this->editingUserId = $user->id;
        $this->editFirstName = $user->first_name ?? '';
        $this->editMiddleName = $user->middle_name ?? '';
        $this->editLastName = $user->last_name ?? '';
        $this->editEmail = $user->email;
        $this->editingRole = $user->role;
        $this->resetValidation();
    }

    public function saveUser(SecurityEventRecorder $events): void
    {
        $user = User::query()
            ->where('role', '!=', User::ROLE_STUDENT)
            ->findOrFail($this->editingUserId);

        Gate::authorize('update', $user);

        $validated = $this->validate([
            'editFirstName' => ['required', 'string', 'max:100'],
            'editMiddleName' => ['nullable', 'string', 'max:100'],
            'editLastName' => ['required', 'string', 'max:100'],
            'editEmail' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $attributes = [
            'first_name' => $validated['editFirstName'],
            'middle_name' => $validated['editMiddleName'] ?: null,
            'last_name' => $validated['editLastName'],
            'name' => trim($validated['editFirstName'].' '.($validated['editMiddleName'] ?? '').' '.$validated['editLastName']),
            'email' => $validated['editEmail'],
            'email_verified_at' => $validated['editEmail'] !== $user->email ? null : $user->email_verified_at,
        ];

        DB::transaction(function () use ($user, $attributes, $events): void {
            $user->forceFill($attributes)->save();

            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: auth()->user(),
                target: $user,
                metadata: ['source' => 'super_admin'],
            );
        });

        session()->flash('status', 'Account details were updated.');
        $this->cancelEdit();
    }

    public function cancelEdit(): void
    {
        $this->reset([
            'editingUserId',
            'editFirstName',
            'editMiddleName',
            'editLastName',
            'editEmail',
        ]);
        $this->editingRole = User::ROLE_CLINIC_STAFF;
        $this->resetValidation();
    }
    public function approveProfileChange(int $requestId, SecurityEventRecorder $events): void
    {
        $changeRequest = ProfileChangeRequest::query()
            ->where('status', ProfileChangeRequest::STATUS_PENDING)
            ->whereHas('user', fn ($query) => $query->where('role', '!=', User::ROLE_STUDENT))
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

            $user = User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->findOrFail($changeRequest->user_id);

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

            $changeRequest->forceFill([
                'status' => ProfileChangeRequest::STATUS_APPROVED,
                'reviewed_by_user_id' => auth()->id(),
                'reviewed_at' => now(),
                'review_note' => null,
            ])->save();

            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: auth()->user(),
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
            ->whereHas('user', fn ($query) => $query->where('role', '!=', User::ROLE_STUDENT))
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
                'reviewed_by_user_id' => auth()->id(),
                'reviewed_at' => now(),
            ])->save();

            $events->record(
                SecurityEvent::PROFILE_UPDATED,
                actor: auth()->user(),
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

    public function changeRole(int $userId, string $role, SecurityEventRecorder $events, ?string $campus = null): void
    {
        $allowedRoles = array_values(array_diff(
            array_unique([
                ...User::CREATABLE_ROLES,
                ...User::query()->whereNotNull('role')->distinct()->pluck('role')->all(),
            ]),
            [User::ROLE_STUDENT, User::ROLE_DISABLED, User::ROLE_SUPER_ADMIN],
        ));

        $normalizedCampus = $campus !== null ? strtoupper(trim($campus)) : null;

        $validated = Validator::make(
            [
                'role' => $role,
                'campus' => $normalizedCampus,
            ],
            [
                'role' => [
                    'required',
                    Rule::in($allowedRoles),
                ],
                'campus' => [
                    'nullable',
                    Rule::in(['QC', 'ANTIPOLO']),
                ],
            ],
        )->validate();

        $actor = auth()->user();

        DB::transaction(function () use ($userId, $validated, $actor, $events): void {
            $user = User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->lockForUpdate()
                ->findOrFail($userId);

            Gate::authorize('update', $user);
            abort_unless(! $user->is($actor), 403);
            abort_unless($user->approval_status === User::APPROVAL_APPROVED, 422);

            $needsCampus = $user->role === User::ROLE_SUPER_ADMIN
                || strtoupper((string) ($user->campus ?? '')) === 'ALL'
                || blank($user->campus);

            if ($needsCampus && blank($validated['campus'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'campus' => 'Please select a campus (QC or Antipolo) when assigning a campus-specific role.',
                ]);
            }

            if ($user->role === $validated['role'] && (! $needsCampus || $user->campus === $validated['campus'])) {
                return;
            }

            $previousRole = $user->role;
            $previousCampus = $user->campus;

            $updates = ['role' => $validated['role']];
            if ($needsCampus || filled($validated['campus'])) {
                $updates['campus'] = $validated['campus'] ?? $user->campus;
            }

            $user->forceFill($updates)->save();

            $events->record(
                SecurityEvent::ACCOUNT_ROLE_CHANGED,
                actor: $actor,
                target: $user,
                metadata: [
                    'from_role' => $previousRole,
                    'to_role' => $validated['role'],
                    'from_campus' => $previousCampus,
                    'to_campus' => $user->campus,
                ],
            );
        });

        session()->flash('status', 'Account role and campus updated and recorded in the security log.');
    }
    public function toggleAccount(int $userId, SecurityEventRecorder $events): void
    {
        $actor = auth()->user();

        $isActive = DB::transaction(function () use ($userId, $actor, $events): bool {
            $user = User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->lockForUpdate()
                ->findOrFail($userId);

            Gate::authorize('update', $user);
            abort_unless(! $user->is($actor), 403);
            abort_unless($user->approval_status === User::APPROVAL_APPROVED, 422);

            $isActive = ! $user->is_active;

            $user->forceFill(['is_active' => $isActive])->save();

            $events->record(
                $isActive ? SecurityEvent::ACCOUNT_ACTIVATED : SecurityEvent::ACCOUNT_DEACTIVATED,
                actor: $actor,
                target: $user,
                metadata: ['is_active' => $isActive],
            );

            return $isActive;
        });

        session()->flash('status', $isActive
            ? 'Account activated and recorded in the security log.'
            : 'Account deactivated and recorded in the security log.');
    }

    public function approveApplication(int $userId, SecurityEventRecorder $events): void
    {
        $actor = auth()->user();

        $user = DB::transaction(function () use ($userId, $actor, $events): User {
            $user = User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);

            Gate::authorize('update', $user);

            $user->forceFill([
                'approval_status' => User::APPROVAL_APPROVED,
                'is_active' => true,
            ])->save();

            $events->record(
                SecurityEvent::APPLICATION_APPROVED,
                actor: $actor,
                target: $user,
                metadata: ['source' => 'super_admin'],
            );

            return $user;
        });

        $deliveryFailed = false;
        try {
            if ($user->isStudent()) { $user->notify(new AccountDecisionNotification(
                'accepted',
                'Your HealthSyncAI application was accepted. Your approved workspace is now available.',
                role: $user->roleLabel(),
            ));
        } } catch (ResendDeliveryException) {
            $deliveryFailed = true;
        }

        session()->flash('status', $deliveryFailed
            ? 'Application approved, but the notification could not be delivered.'
            : 'Application approved and applicant notified.');
    }

            public function rejectApplication(int $userId, SecurityEventRecorder $events): void
    {
        $actor = auth()->user();

        $user = User::query()
            ->where('approval_status', User::APPROVAL_PENDING)
            ->findOrFail($userId);

        Gate::authorize('update', $user);

        // 1. Send the rejection email BEFORE deleting the user record
        $deliveryFailed = false;
        try {
            if ($user->isStudent()) { $user->notify(new AccountDecisionNotification(
                'rejected',
                'Your HealthSyncAI application was not accepted. You may reapply using this email address or contact the clinic administrator if you believe this decision was made in error.',
                $user->roleLabel(),
            ));
        } } catch (ResendDeliveryException) {
            $deliveryFailed = true;
        }

        // 2. Log the rejection in SecurityEvent (preserving email/name in metadata) and delete the user row
        DB::transaction(function () use ($user, $actor, $events): void {
            $events->record(
                SecurityEvent::APPLICATION_REJECTED,
                actor: $actor,
                metadata: [
                    'source' => 'super_admin',
                    'rejected_email' => $user->email,
                    'rejected_name' => $user->name,
                    'rejected_role' => $user->role,
                ],
            );

            $user->delete();
        });

        session()->flash('status', $deliveryFailed
            ? 'Application rejected and record removed (email freed), though the notification email could not be delivered.'
            : 'Application rejected, applicant notified, and record removed so the email can be reused.');
    }

    public function render(): View
    {
        $search = '%'.$this->search.'%';

        return view('livewire.super-admin.accounts', [
            'accounts' => User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->when($this->roleFilter !== '', fn ($query) => $query->where('role', $this->roleFilter))
                ->when($this->campusFilter !== '', function ($query) {
                    $campus = strtolower(trim($this->campusFilter));
                    if ($campus === 'all') {
                        $query->where(function ($q) {
                            $q->whereRaw('LOWER(campus) = ?', ['all'])
                              ->orWhere('role', User::ROLE_SUPER_ADMIN);
                        });
                    } else {
                        $query->whereRaw('LOWER(COALESCE(campus, ?)) = ?', ['qc', $campus])
                              ->where('role', '!=', User::ROLE_SUPER_ADMIN);
                    }
                })
                ->when($this->search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', $search)
                        ->orWhere('email', 'like', $search);
                }))
                ->orderByRaw("CASE WHEN approval_status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('created_at')
                ->orderBy('name')
                ->paginate(15),
            'pendingApplications' => User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->where('approval_status', User::APPROVAL_PENDING)
                ->orderBy('created_at')
                ->paginate(10, pageName: 'pendingPage'),
            'pendingProfileChanges' => ProfileChangeRequest::query()
                ->with('user:id,name,email')
                ->whereHas('user', fn ($query) => $query->where('role', '!=', User::ROLE_STUDENT))
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->orderBy('submitted_at')
                ->paginate(10, pageName: 'profileChangesPage'),
            'managedRoles' => User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->distinct()
                ->orderBy('role')
                ->pluck('role'),
            'pendingCount' => User::query()
                ->where('role', '!=', User::ROLE_STUDENT)
                ->where('approval_status', User::APPROVAL_PENDING)
                ->count(),
            'clinicStaffCount' => User::query()->where('role', User::ROLE_CLINIC_STAFF)->count(),
            'inactiveClinicStaffCount' => User::query()
                ->where('role', User::ROLE_CLINIC_STAFF)
                ->where('is_active', false)
                ->count(),
            'adminCount' => User::query()->where('role', User::ROLE_ADMIN)->count(),
        ]);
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
