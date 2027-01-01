<?php

namespace App\Actions\SuperAdmin;

use App\Models\SecurityEvent;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\SecurityEventRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProvisionAccount
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function create(?User $actor, array $input): User
    {
        abort_unless($actor instanceof User, 403);
        Gate::forUser($actor)->authorize('create', User::class);

        $validated = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['required', Rule::in(User::CREATABLE_ROLES)],
            'campus' => ['nullable', 'string', 'max:50'],
            'school_id' => [
                'exclude_unless:role,'.User::ROLE_STUDENT,
                'required',
                'string',
                'max:100',
                'unique:student_profiles,school_id',
            ],
            'year_level' => [
                'exclude_unless:role,'.User::ROLE_STUDENT,
                'required',
                Rule::in(User::STUDENT_YEAR_LEVELS),
            ],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
        ])->validate();

        return DB::transaction(function () use ($validated, $actor): User {
            $user = User::query()->create([
                'name' => trim($validated['first_name'].' '.($validated['middle_name'] ?? '').' '.$validated['last_name']),
                'first_name' => $validated['first_name'],
                'middle_name' => $validated['middle_name'] ?? null,
                'last_name' => $validated['last_name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'campus' => $validated['role'] === User::ROLE_SUPER_ADMIN ? 'ALL' : ($validated['campus'] ?? 'QC'),
            'approval_status' => User::APPROVAL_APPROVED,
            'is_active' => true,
            ]);

            if ($user->isStudent()) {
                StudentProfile::query()->create([
                    'user_id' => $user->id,
                    'school_id' => $validated['school_id'],
                    'first_name' => $validated['first_name'],
                    'middle_name' => $validated['middle_name'] ?? null,
                    'last_name' => $validated['last_name'],
                    'year_level' => $validated['year_level'],
                    'verification_status' => StudentProfile::VERIFICATION_PENDING,
                ]);
            }

            app(SecurityEventRecorder::class)->record(
                SecurityEvent::ACCOUNT_CREATED,
                actor: $actor,
                target: $user,
                metadata: ['source' => 'super_admin'],
            );

            if (! $user->isStudent()) {
                try {
                    $user->notify(new \App\Notifications\StaffAccountCreatedNotification((string) $validated['password']));
                } catch (\Throwable) {}
            }

            return $user;
        });
    }
}
