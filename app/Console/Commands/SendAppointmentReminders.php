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
#[Description('Send reminders for confirmed appointments scheduled tomorrow')]
class SendAppointmentReminders extends Command
{
    public function handle(): int
    {
        if (! config('app.appointment_reminders_enabled')) {
            $this->info('Appointment reminders are disabled.');

            return self::SUCCESS;
        }

        $tomorrow = ClinicTime::today()->addDay()->toDateString();
        $appointments = ClinicTime::whereBusinessDate(
            Appointment::query(),
            'scheduled_at',
            $tomorrow,
        )
            ->with([
                'patient:id,first_name,middle_name,last_name,email',
                'checkIn:id,email',
            ])
            ->where('status', 'scheduled')
            ->whereNull('reminder_sent_at')
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->get();
        $processedCount = 0;

        foreach ($appointments as $appointment) {
            $patient = $appointment->patient;

            if ($patient === null) {
                continue;
            }

            $email = $appointment->checkIn?->email ?: $patient->email;

            if (blank($email)) {
                continue;
            }

            $reminderEligible = ClinicTime::whereBusinessDate(
                $appointment->newQuery()
                    ->whereKey($appointment->id)
                    ->where('status', 'scheduled'),
                'scheduled_at',
                $tomorrow,
            )
                ->whereNull('reminder_sent_at')
                ->exists();

            if (! $reminderEligible) {
                continue;
            }

            $statusUrl = $appointment->checkIn === null
                ? URL::temporarySignedRoute(
                    'patient-appointments.manage',
                    now()->addDays(30),
                    ['appointment' => $appointment],
                )
                : URL::temporarySignedRoute(
                    'patient-visits.status',
                    now()->addDays(30),
                    ['checkIn' => $appointment->checkIn],
                );

            Notification::route('mail', $email)->notify(
                new PatientAppointmentReminderNotification(
                    appointmentId: $appointment->id,
                    patientName: $patient->full_name,
                    appointmentCode: $appointment->appointment_code,
                    scheduledAt: ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j · g:i A'),
                    appointmentDate: ClinicTime::formatAppointment($appointment->scheduled_at, 'l, F j, Y'),
                    appointmentTime: ClinicTime::formatAppointment($appointment->scheduled_at, 'g:i A'),
                    statusUrl: $statusUrl,
                    idempotencyKey: "appointment-reminder-{$appointment->id}-{$appointment->scheduled_at->timestamp}",
                ),
            );

            $processedCount++;
        }

        $this->info("Processed {$processedCount} appointment reminder(s).");

        return self::SUCCESS;
    }
}
