<?php

namespace App\Livewire;

use App\Models\ProfileChangeRequest;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Notifications\AccountProfileChangeDecisionNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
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
        $user = User::query()->findOrFail($userId);
        $this->editingUserId = $user->id;
        $this->firstName = $user->first_name ?? '';
        $this->middleName = $user->middle_name ?? '';
        $this->lastName = $user->last_name ?? '';
        $this->email = $user->email;
        $this->role = $user->role;
    }

    public function saveUser(): void
    {
        $user = User::query()->findOrFail($this->editingUserId);

        $validated = $this->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in([
                User::ROLE_CLINIC_STAFF,
                User::ROLE_ADMIN,
            ])],
        ]);
        $roleChanged = $user->role !== $validated['role'];
        $requiresReview = $roleChanged
            && $validated['role'] === User::ROLE_CLINIC_STAFF
            && ! $user->is($this->getCurrentUser());

        $attributes = [
            'first_name' => $validated['firstName'],
            'middle_name' => $validated['middleName'] ?: null,
            'last_name' => $validated['lastName'],
            'name' => trim($validated['firstName'].' '.($validated['middleName'] ?? '').' '.$validated['lastName']),
            'email' => $validated['email'],
            'email_verified_at' => $validated['email'] !== $user->email ? null : $user->email_verified_at,
            'role' => $validated['role'],
        ];

        if ($requiresReview) {
            $attributes['approval_status'] = User::APPROVAL_PENDING;
            $attributes['is_active'] = false;
        }

        $user->forceFill($attributes)->save();

        session()->flash('status', 'Account details were updated.');
        $this->cancelEdit();
    }

    public function approveProfileChange(int $requestId): void
    {
        $changeRequest = ProfileChangeRequest::query()
            ->where('status', ProfileChangeRequest::STATUS_PENDING)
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

        DB::transaction(function () use ($changeRequest, $changes): void {
            $changeRequest = ProfileChangeRequest::query()
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->findOrFail($changeRequest->id);
            $user = User::query()->findOrFail($changeRequest->user_id);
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
        });

        $changeRequest->user->notify(new AccountProfileChangeDecisionNotification(
            'approved',
            'Your profile change request was approved and your updated information is now active.',
        ));
        session()->flash('status', 'Profile changes approved and the user has been notified.');
    }

    public function rejectProfileChange(int $requestId): void
    {
        $changeRequest = ProfileChangeRequest::query()
            ->where('status', ProfileChangeRequest::STATUS_PENDING)
            ->findOrFail($requestId);
        DB::transaction(function () use ($changeRequest): void {
            $changeRequest = ProfileChangeRequest::query()
                ->where('status', ProfileChangeRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->findOrFail($changeRequest->id);
            $changeRequest->forceFill([
                'status' => ProfileChangeRequest::STATUS_REJECTED,
                'reviewed_by_user_id' => $this->getCurrentUser()->id,
                'reviewed_at' => now(),
            ])->save();
        });

        $changeRequest->user->notify(new AccountProfileChangeDecisionNotification(
            'rejected',
            'Your profile change request was not approved. Your current profile information remains unchanged.',
        ));
        session()->flash('status', 'Profile changes rejected and the user has been notified.');
    }

    public function acceptApplication(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        abort_unless(
            $user->role === User::ROLE_CLINIC_STAFF
                && $user->approval_status === User::APPROVAL_PENDING,
            422,
        );

        $user->forceFill([
            'approval_status' => User::APPROVAL_APPROVED,
            'is_active' => true,
        ])->save();

        $user->notify(new AccountDecisionNotification(
            'accepted',
            'Your HealthSyncAI application was accepted. Your approved workspace is now available.',
        ));
        session()->flash('status', 'Application accepted and applicant notified.');
    }

    public function rejectApplication(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        abort_unless(
            $user->role === User::ROLE_CLINIC_STAFF
                && $user->approval_status === User::APPROVAL_PENDING,
            422,
        );

        $user->forceFill([
            'approval_status' => User::APPROVAL_REJECTED,
            'is_active' => false,
        ])->save();

        $user->notify(new AccountDecisionNotification(
            'rejected',
            'Your HealthSyncAI application was not accepted. Contact the clinic administrator if you believe this decision was made in error.',
        ));
        session()->flash('status', 'Application rejected and applicant notified.');
    }

    public function toggleAccount(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        abort_unless(! $user->is($this->getCurrentUser()), 403);
        abort_unless($user->isClinicStaff(), 422);
        abort_unless($user->approval_status === User::APPROVAL_APPROVED, 422);

        $user->forceFill(['is_active' => ! $user->is_active])->save();
        session()->flash('status', $user->is_active ? 'Account activated.' : 'Account deactivated.');
    }

    public function cancelEdit(): void
    {
        $this->reset(
            'editingUserId',
            'firstName',
            'middleName',
            'lastName',
            'email',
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
                ->whereIn('role', [User::ROLE_CLINIC_STAFF, User::ROLE_ADMIN])
                ->where('approval_status', User::APPROVAL_APPROVED)
                ->where('is_active', true)
                ->where('last_seen_at', '>=', now()->subMinutes(2))
                ->orderByDesc('last_seen_at')
                ->get(['id', 'name', 'role', 'last_seen_at']),
            'pendingCount' => User::query()
                ->where('role', User::ROLE_CLINIC_STAFF)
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

    private function getCurrentUser(): User
    {
        return auth()->user();
    }
}
