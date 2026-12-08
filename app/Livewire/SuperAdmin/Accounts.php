<?php

namespace App\Livewire\SuperAdmin;

use App\Exceptions\ResendDeliveryException;
use App\Livewire\Concerns\AuthorizesSuperAdmin;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Services\SecurityEventRecorder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class Accounts extends Component
{
    use AuthorizesSuperAdmin;
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedRoleFilter(): void
    {
        if (! in_array($this->roleFilter, ['', User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN, User::ROLE_STUDENT], true)) {
            $this->roleFilter = '';
        }

        $this->resetPage();
    }

    public function changeRole(int $userId, string $role, SecurityEventRecorder $events): void
    {
        $validated = validator(
            ['role' => $role],
            ['role' => ['required', Rule::in([User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN])]],
        )->validate();
        $actor = auth()->user();

        DB::transaction(function () use ($userId, $validated, $actor, $events): void {
            $user = User::query()
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN])
                ->lockForUpdate()
                ->findOrFail($userId);
            abort_unless($user->approval_status === User::APPROVAL_APPROVED, 422);

            if ($user->role === $validated['role']) {
                return;
            }

            $previousRole = $user->role;
            $user->forceFill(['role' => $validated['role']])->save();
            $events->record(
                SecurityEvent::ACCOUNT_ROLE_CHANGED,
                actor: $actor,
                target: $user,
                metadata: [
                    'from_role' => $previousRole,
                    'to_role' => $validated['role'],
                ],
            );
        });

        session()->flash('status', 'Account role updated and recorded in the security log.');
    }

    public function toggleAccount(int $userId, SecurityEventRecorder $events): void
    {
        $actor = auth()->user();
        $isActive = DB::transaction(function () use ($userId, $actor, $events): bool {
            $user = User::query()
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN, User::ROLE_STUDENT])
                ->lockForUpdate()
                ->findOrFail($userId);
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
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN, User::ROLE_STUDENT])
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
                actor: $actor,
                target: $user,
                metadata: ['source' => 'super_admin'],
            );

            return $user;
        });

        $deliveryFailed = false;
        try {
            $user->notify(new AccountDecisionNotification(
                'accepted',
                'Your HealthSyncAI application was accepted. Your approved workspace is now available.',
                role: $user->roleLabel(),
            ));
        } catch (ResendDeliveryException) {
            $deliveryFailed = true;
        }

        session()->flash('status', $deliveryFailed
            ? 'Application approved, but the notification could not be delivered.'
            : 'Application approved and applicant notified.');
    }

    public function rejectApplication(int $userId, SecurityEventRecorder $events): void
    {
        $actor = auth()->user();
        $user = DB::transaction(function () use ($userId, $actor, $events): User {
            $user = User::query()
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN, User::ROLE_STUDENT])
                ->where('approval_status', User::APPROVAL_PENDING)
                ->lockForUpdate()
                ->findOrFail($userId);
            $user->forceFill([
                'approval_status' => User::APPROVAL_REJECTED,
                'is_active' => false,
            ])->save();
            $events->record(
                SecurityEvent::APPLICATION_REJECTED,
                actor: $actor,
                target: $user,
                metadata: ['source' => 'super_admin'],
            );

            return $user;
        });

        $deliveryFailed = false;
        try {
            $user->notify(new AccountDecisionNotification(
                'rejected',
                'Your HealthSyncAI application was not accepted. Contact the clinic administrator if you believe this decision was made in error.',
                role: $user->roleLabel(),
            ));
        } catch (ResendDeliveryException) {
            $deliveryFailed = true;
        }

        session()->flash('status', $deliveryFailed
            ? 'Application rejected, but the notification could not be delivered.'
            : 'Application rejected and applicant notified.');
    }

    public function render(): View
    {
        $search = '%'.$this->search.'%';

        return view('livewire.super-admin.accounts', [
            'accounts' => User::query()
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN, User::ROLE_STUDENT])
                ->when($this->roleFilter !== '', fn ($query) => $query->where('role', $this->roleFilter))
                ->when($this->search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', $search)
                        ->orWhere('email', 'like', $search);
                }))
                ->orderBy('role')
                ->orderBy('name')
                ->paginate(15),
            'pendingApplications' => User::query()
                ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_CLINIC_STAFF, User::ROLE_PHYSICIAN, User::ROLE_STUDENT])
                ->where('approval_status', User::APPROVAL_PENDING)
                ->orderBy('created_at')
                ->paginate(10, pageName: 'pendingPage'),
        ]);
    }
}
