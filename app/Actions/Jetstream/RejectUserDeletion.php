<?php

namespace App\Actions\Jetstream;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Jetstream\Contracts\DeletesUsers;

class RejectUserDeletion implements DeletesUsers
{
    public function delete(User $user): void
    {
        Gate::authorize('delete', $user);
    }
}
