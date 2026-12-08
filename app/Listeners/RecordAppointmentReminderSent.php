<?php

namespace App\Listeners;

use App\Models\Appointment;
use App\Notifications\Channels\ResendTemplateChannel;
use App\Notifications\PatientAppointmentReminderNotification;
use Illuminate\Notifications\Events\NotificationSent;

class RecordAppointmentReminderSent
{
    public function handle(NotificationSent $event): void
    {
        if (! $event->notification instanceof PatientAppointmentReminderNotification
            || $event->channel !== ResendTemplateChannel::class
            || $event->response !== true) {
            return;
        }

        Appointment::query()
            ->whereKey($event->notification->appointmentId)
            ->where('status', 'scheduled')
            ->whereNull('reminder_sent_at')
            ->update(['reminder_sent_at' => now()]);
    }
}
