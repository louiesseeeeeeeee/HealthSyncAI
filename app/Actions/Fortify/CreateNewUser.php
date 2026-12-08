<?php

namespace App\Actions\Fortify;

use App\Exceptions\ResendDeliveryException;
use App\Models\User;
use App\Notifications\NewStaffRegistrationNotification;
use App\Support\ClinicTime;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Jetstream\Jetstream;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'role' => ['required', Rule::in([
                User::ROLE_CLINIC_STAFF,
                User::ROLE_ADMIN,
                User::ROLE_STUDENT,
            ])],
            'school_id' => [
                'exclude_unless:role,'.User::ROLE_STUDENT,
                'required',
                'string',
                'max:100',
                'unique:users,school_id',
            ],
            'year_level' => [
                'exclude_unless:role,'.User::ROLE_STUDENT,
                'required',
                Rule::in(User::STUDENT_YEAR_LEVELS),
            ],
            'password' => $this->passwordRules(),
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature() ? ['accepted', 'required'] : '',
        ])->validate();

        $user = User::create([
            'name' => trim($input['first_name'].' '.($input['middle_name'] ?? '').' '.$input['last_name']),
            'first_name' => $input['first_name'],
            'middle_name' => $input['middle_name'] ?? null,
            'last_name' => $input['last_name'],
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
            'role' => $input['role'],
            'school_id' => $input['school_id'] ?? null,
            'year_level' => $input['year_level'] ?? null,
            'approval_status' => User::APPROVAL_PENDING,
            'is_active' => false,
        ]);

        $administrators = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('approval_status', User::APPROVAL_APPROVED)
            ->where('is_active', true)
            ->get();

        try {
            Notification::send($administrators, new NewStaffRegistrationNotification(
                staffName: $user->name,
                staffEmail: $user->email,
                staffRole: $user->roleLabel(),
                registeredAt: ClinicTime::formatSystemTimestamp($user->created_at, 'l, F j · g:i A'),
                staffUserId: $user->id,
            ));
        } catch (ResendDeliveryException $exception) {
            Log::warning('New account application notification delivery failed.', [
                'user_id' => $user->id,
                'exception' => $exception::class,
            ]);
        }

        return $user;
    }
}
