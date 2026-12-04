<?php

namespace App\Livewire;

use App\Models\ProfileChangeRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

class AccountProfile extends Component
{
    use WithFileUploads;

    public string $firstName = '';

    public string $middleName = '';

    public string $lastName = '';

    public string $email = '';

    public string $role = User::ROLE_CLINIC_STAFF;

    public $photo = null;

    public function mount(): void
    {
        $user = $this->currentUser();

        $this->firstName = $user->first_name ?? '';
        $this->middleName = $user->middle_name ?? '';
        $this->lastName = $user->last_name ?? '';
        $this->email = $user->email;
        $this->role = $user->role;
    }

    public function saveProfile(): void
    {
        $user = $this->currentUser();
        $rules = [
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ];

        if ($user->isAdmin()) {
            $rules['role'] = ['required', Rule::in([
                User::ROLE_CLINIC_STAFF,
                User::ROLE_ADMIN,
            ])];
        }

        $validated = $this->validate($rules);

        $changes = [
            'first_name' => trim($validated['firstName']),
            'middle_name' => filled($validated['middleName']) ? trim($validated['middleName']) : null,
            'last_name' => trim($validated['lastName']),
            'email' => trim($validated['email']),
        ];

        if ($user->isAdmin()) {
            $user->forceFill([
                ...$changes,
                'name' => $this->fullName($changes),
                'role' => $validated['role'],
                'email_verified_at' => $changes['email'] !== $user->email ? null : $user->email_verified_at,
            ])->save();

            session()->flash('status', 'Your profile was updated immediately because you are an administrator.');
            $this->role = $user->fresh()->role;

            return;
        }

        $currentValues = [
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
        ];
        $changes = array_filter(
            $changes,
            fn (mixed $value, string $key): bool => $value !== $currentValues[$key],
            ARRAY_FILTER_USE_BOTH,
        );

        if ($changes === []) {
            session()->flash('status', 'There are no profile changes to submit.');

            return;
        }

        ProfileChangeRequest::query()->updateOrCreate(
            ['user_id' => $user->id, 'status' => ProfileChangeRequest::STATUS_PENDING],
            [
                'changes' => $changes,
                'submitted_at' => now(),
                'reviewed_by_user_id' => null,
                'reviewed_at' => null,
                'review_note' => null,
            ],
        );

        session()->flash('status', 'Your profile changes were sent to an administrator for approval. Your current information stays unchanged until they are reviewed.');
    }

    public function saveProfilePhoto(): void
    {
        $validated = $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $this->currentUser()->updateProfilePhoto($validated['photo']);
        $this->reset('photo');
        session()->flash('status', 'Your profile photo was updated.');
    }

    public function removeProfilePhoto(): void
    {
        $this->currentUser()->deleteProfilePhoto();
        $this->reset('photo');
        session()->flash('status', 'Your profile photo was removed.');
    }

    public function render(): View
    {
        return view('livewire.account-profile', [
            'latestChangeRequest' => ProfileChangeRequest::query()
                ->where('user_id', $this->currentUser()->id)
                ->latest('submitted_at')
                ->first(),
        ]);
    }

    private function currentUser(): User
    {
        return auth()->user();
    }

    /**
     * @param  array{first_name: string, middle_name: ?string, last_name: string}  $attributes
     */
    private function fullName(array $attributes): string
    {
        return trim(implode(' ', array_filter([
            $attributes['first_name'],
            $attributes['middle_name'],
            $attributes['last_name'],
        ], fn (?string $value): bool => filled($value))));
    }
}
