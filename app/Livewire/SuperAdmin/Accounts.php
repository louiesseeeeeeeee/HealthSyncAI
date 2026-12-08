<?php

namespace App\Livewire\SuperAdmin;

use App\Actions\SuperAdmin\ProvisionAccount;
use App\Exceptions\ResendDeliveryException;
use App\Livewire\Concerns\AuthorizesSuperAdmin;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Notifications\AccountDecisionNotification;
use App\Services\SecurityEventRecorder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class Accounts extends Component
{
    use AuthorizesSuperAdmin;
    use WithPagination;

    public string $search = '';

    public string $roleFilter = '';

    public string $firstName = '';

    public string $middleName = '';

    public string $lastName = '';

    public string $email = '';

    public string $role = User::ROLE_CLINIC_STAFF;

    public string $schoolId = '';

    public string $yearLevel = '';

    public string $password = '';

    public string $passwordConfirmation = '';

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

    public function createAccount(ProvisionAccount $provisionAccount): void
    {
        $provisionAccount->create(auth()->user(), [
            'first_name' => $this->firstName,
            'middle_name' => $this->middleName,
            'last_name' => $this->lastName,
            'email' => $this->email,
            'role' => $this->role,
            'school_id' => $this->schoolId,
            'year_level' => $this->yearLevel,
            'password' => $this->password,
            'password_confirmation' => $this->passwordConfirmation,
        ]);

        $this->reset(
            'firstName',
            'middleName',
            'lastName',
            'email',
            'schoolId',
            'yearLevel',
            'password',
            'passwordConfirmation',
        );
        $this->role = User::ROLE_CLINIC_STAFF;
        session()->flash('status', 'Account created as pending. Approve it after completing any required identity review.');
    }

    public function changeRole(int $userId, string $role, SecurityEventRecorder $events): void
    {
        $allowedRoles = array_values(array_unique([
            ...User::CREATABLE_ROLES,
            ...User::query()->whereNotNull('role')->distinct()->pluck('role')->all(),
        ]));
        $validated = validator(
            ['role' => $role],
            ['role' => [
                'required',
                Rule::in($allowedRoles),
                Rule::notIn([User::ROLE_DISABLED, User::ROLE_SUPER_ADMIN]),
            ]],
        )->validate();
        $actor = auth()->user();

        DB::transaction(function () use ($userId, $validated, $actor, $events): void {
            $user = User::query()
                ->with('studentProfile')
                ->lockForUpdate()
                ->findOrFail($userId);
            Gate::authorize('update', $user);
            abort_unless(! $user->is($actor), 403);
            abort_unless($user->approval_status === User::APPROVAL_APPROVED, 422);
            abort_if(
                $validated['role'] === User::ROLE_STUDENT
                    && ! $user->studentProfile?->isVerified(),
                422,
            );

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
                ->with('studentProfile')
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
                ->where('approval_status', User::APPROVAL_PENDING)
                ->with('studentProfile')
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
                ->with('studentProfile')
                ->when($this->roleFilter !== '', fn ($query) => $query->where('role', $this->roleFilter))
                ->when($this->search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', $search)
                        ->orWhere('email', 'like', $search);
                }))
                ->orderBy('role')
                ->orderBy('name')
                ->paginate(15),
            'pendingApplications' => User::query()
                ->with('studentProfile')
                ->where('approval_status', User::APPROVAL_PENDING)
                ->orderBy('created_at')
                ->paginate(10, pageName: 'pendingPage'),
            'managedRoles' => User::query()->distinct()->orderBy('role')->pluck('role'),
        ]);
    }
}
