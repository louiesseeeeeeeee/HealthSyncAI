<?php

namespace App\Livewire;

use App\Models\User;
use App\Notifications\AppointmentDuplicateDetected;
use App\Notifications\PatientAppointmentDuplicateDetected;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class UserPresence extends Component
{
    public function mount(): void
    {
        $this->heartbeat();
    }

    public function heartbeat(): void
    {
        $user = auth()->user();

        if (! $user instanceof User
            || ! $user->hasWorkspaceAccess()
            || (! $user->isClinicStaff() && ! $user->isAdmin() && ! $user->isStudent())) {
            return;
        }

        DB::table('users')
            ->where('id', $user->id)
            ->update(['last_seen_at' => now()]);
    }

    public function dismissNotification(string $notificationId): void
    {
        $user = auth()->user();

        abort_unless($user instanceof User && $user->hasWorkspaceAccess() && $user->isClinicStaff(), 403);

        $user->unreadNotifications()
            ->whereKey($notificationId)
            ->whereIn('type', [
                AppointmentDuplicateDetected::class,
                PatientAppointmentDuplicateDetected::class,
            ])
            ->firstOrFail()
            ->markAsRead();
    }

    public function render(): View
    {
        $user = auth()->user();

        $notifications = $user instanceof User && $user->hasWorkspaceAccess() && $user->isClinicStaff()
            ? $user->unreadNotifications()
                ->whereIn('type', [
                    AppointmentDuplicateDetected::class,
                    PatientAppointmentDuplicateDetected::class,
                ])
                ->latest()
                ->limit(3)
                ->get()
            : collect();

        return view('livewire.user-presence', [
            'notifications' => $notifications,
        ]);
    }
}
