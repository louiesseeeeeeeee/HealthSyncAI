<?php

namespace App\Livewire\Concerns;

trait AuthorizesSuperAdmin
{
    public function bootAuthorizesSuperAdmin(): void
    {
        $user = auth()->user();

        abort_unless($user?->hasWorkspaceAccess() && $user->isSuperAdmin(), 403);
    }
}
