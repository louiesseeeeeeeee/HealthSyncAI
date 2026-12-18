<?php
namespace App\Console\Commands;

use App\Models\Appointment;
use App\Notifications\PatientAppointmentReminderNotification;
use App\Support\ClinicTime;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

#[Signature('app:send-appointment-reminders')]
#[Description('Send appointment reminders (skips >=10 PM day-before reminders and sends 2-hour live queue reminders)')]
class SendAppointmentReminders extends Command
{
    public function handle(): int
    {
        if (! config('app.appointment_reminders_enabled')) return self::SUCCESS;
        $now = ClinicTime::now();
        $count = 0;
        if ($now->hour < 22) {
            foreach (ClinicTime::whereBusinessDate(Appointment::query(), 'scheduled_at', $now->copy()->addDay()->toDateString())->with(['patient:id,first_name,middle_name,last_name,email', 'checkIn:id,email'])->where('status', 'scheduled')->whereNull('reminder_sent_at')->get() as $appt) {
                $email = $appt->checkIn?->email ?: $appt->patient?->email;
                if ($appt->patient === null || blank($email)) continue;
                $url = $appt->checkIn === null ? URL::temporarySignedRoute('patient-appointments.manage', now()->addDays(30), ['appointment' => $appt]) : URL::temporarySignedRoute('patient-visits.status', now()->addDays(30), ['checkIn' => $appt->checkIn]);
                Notification::route('mail', $email)->notify(new PatientAppointmentReminderNotification($appt->id, $appt->patient->full_name, $appt->appointment_code, ClinicTime::formatAppointment($appt->scheduled_at, 'l, F j · g:i A'), ClinicTime::formatAppointment($appt->scheduled_at, 'l, F j, Y'), ClinicTime::formatAppointment($appt->scheduled_at, 'g:i A'), $url, "appointment-reminder-day-{$appt->id}-{$appt->scheduled_at->timestamp}", 'day_before'));
                $count++;
            }
        }
        foreach (ClinicTime::whereBusinessDate(Appointment::query(), 'scheduled_at', $now->toDateString())->with(['patient:id,first_name,middle_name,last_name,email', 'checkIn:id,email'])->where('status', 'scheduled')->get() as $appt) {
            $email = $appt->checkIn?->email ?: $appt->patient?->email;
            if ($appt->patient === null || blank($email) || $appt->scheduled_at === null) continue;
            $mins = $now->diffInMinutes(ClinicTime::parseAppointment($appt->scheduled_at->toDateTimeString()), false);
            if ($mins < 0 || $mins > 135) continue;
            $url = $appt->checkIn === null ? URL::temporarySignedRoute('patient-appointments.manage', now()->addDays(30), ['appointment' => $appt]) : URL::temporarySignedRoute('patient-visits.status', now()->addDays(30), ['checkIn' => $appt->checkIn]);
            Notification::route('mail', $email)->notify(new PatientAppointmentReminderNotification($appt->id, $appt->patient->full_name, $appt->appointment_code, ClinicTime::formatAppointment($appt->scheduled_at, 'l, F j · g:i A'), ClinicTime::formatAppointment($appt->scheduled_at, 'l, F j, Y'), ClinicTime::formatAppointment($appt->scheduled_at, 'g:i A'), $url, "appointment-reminder-2hr-{$appt->id}-{$appt->scheduled_at->timestamp}", 'two_hours_before'));
            $count++;
        }
        $this->info("Processed {$count} appointment reminder(s).");
        return self::SUCCESS;
    }
}
