<?php

namespace App\Notifications;

use App\Models\CheckIn;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewPatientCheckInNotification extends Notification
{
    use Queueable;

    public function __construct(public CheckIn $checkIn)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $patientName = trim("{$this->checkIn->first_name} {$this->checkIn->last_name}");
        $visitLabel = $this->checkIn->visit_type === 'online_appointment'
            ? 'online appointment request'
            : 'walk-in check-in';

        $url = \Illuminate\Support\Facades\Route::has('check-ins')
            ? route('check-ins', ['checkIn' => $this->checkIn->id])
            : url('/check-ins');

        return [
            'title' => 'New Patient Check-In',
            'message' => "{$patientName} submitted a {$visitLabel} that needs review.",
            'url' => $url,
        ];
    }
}
