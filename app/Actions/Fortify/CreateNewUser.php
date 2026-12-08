<?php

namespace App\Actions\Fortify;

use App\Actions\SuperAdmin\ProvisionAccount;
use App\Models\User;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    /**
     * Validate and create a user through the Super Admin account workflow.
     *
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        return app(ProvisionAccount::class)->create(auth()->user(), $input);
    }
}
