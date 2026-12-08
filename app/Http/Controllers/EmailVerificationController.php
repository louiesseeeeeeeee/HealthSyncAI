<?php

namespace App\Http\Controllers;

use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = $request->user();

        if (! $user
            || ! hash_equals((string) $user->getKey(), $id)
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            if ($user?->isSuperAdmin()) {
                return redirect()
                    ->route('super-admin.dashboard')
                    ->with(
                        'status',
                        'This verification link is invalid, expired, or belongs to another account. Super Admin access does not require email verification; no account changes were made.',
                    );
            }

            return redirect()
                ->route('verification.notice')
                ->with('status', 'This verification link is invalid, expired, or belongs to another account. Request a new verification email.');
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        if ($user->hasWorkspaceAccess() && $user->isStudent()) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->with('status', 'Email verified successfully. Student accounts do not have a dedicated workspace; contact your administrator.');
        }

        $destination = match (true) {
            $user->hasWorkspaceAccess() && $user->isSuperAdmin() => route('super-admin.dashboard'),
            $user->hasWorkspaceAccess() && $user->isPhysician() => route('physician.consultations'),
            default => route('dashboard'),
        };

        return redirect()
            ->to($destination)
            ->with('status', 'Email Verified Successfully.');
    }
}
