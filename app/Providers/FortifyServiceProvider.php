<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Http\Controllers\EmailVerificationController;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(RedirectIfTwoFactorAuthenticatable::class);

        Fortify::authenticateUsing(function (Request $request) {
            $request->validate([
                'email' => ['required', 'email'],
                'password' => ['required', 'string'],
                'login_campus' => ['nullable', 'string'],
            ]);

            $user = User::where('email', $request->email)->first();

            if (! $user || ! Hash::check($request->password, $user->password)) {
                return null;
            }

            if (! $user->is_active || $user->approval_status !== User::APPROVAL_APPROVED) {
                throw ValidationException::withMessages([
                    'email' => ['Your account is not active or pending approval.'],
                ]);
            }

            $selectedCampus = strtolower(trim((string) $request->input('login_campus')));

            // Super Admin accounts are strictly for All Campuses oversight only
            if ($user->isSuperAdmin()) {
                if ($selectedCampus !== 'all') {
                    throw ValidationException::withMessages([
                        'email' => ['Super Admin accounts must sign in using the Super Admin (All Campuses) workspace.'],
                    ]);
                }

                session(['active_campus' => 'all']);

                return $user;
            }

            // Campus Staff, Admins, and Physicians must match their assigned campus
            $userCampus = strtolower($user->campus ?: 'qc');

            if ($selectedCampus === 'all') {
                throw ValidationException::withMessages([
                    'email' => ['Only Super Admin accounts can sign in to the All Campuses workspace.'],
                ]);
            }

            if (in_array($selectedCampus, ['qc', 'antipolo'], true) && $userCampus !== $selectedCampus) {
                $assignedLabel = $userCampus === 'qc' ? 'Quezon City' : 'Antipolo';
                $selectedLabel = $selectedCampus === 'qc' ? 'Quezon City' : 'Antipolo';

                throw ValidationException::withMessages([
                    'email' => ["This account is assigned to the {$assignedLabel} campus, not {$selectedLabel}."],
                ]);
            }

            session(['active_campus' => $userCampus]);

            return $user;
        });

        Route::middleware(['web', 'auth:web', 'signed', 'throttle:6,1'])
            ->get('/email/verify/{id}/{hash}', EmailVerificationController::class)
            ->name('verification.verify');

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }
}
