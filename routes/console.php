<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');


\Illuminate\Support\Facades\Artisan::command('clinic:notify-missed-appointments', function () {
    $now = now('Asia/Manila');
    $today = $now->toDateString();
    $isSat = $now->isSaturday();

    foreach (['qc', 'antipolo'] as $campusKey) {
        $hours = \App\Models\ClinicHoursSetting::forCampus($campusKey);
        if ($now->isSunday()) {
            continue;
        }
        $isOpen = $isSat ? $hours->saturday_open : $hours->weekday_open;
        $endStr = $isSat ? $hours->saturday_end : $hours->weekday_end;
        if (! $isOpen || ! $endStr) {
            continue;
        }

        $closingTime = \Carbon\Carbon::parse($today . ' ' . $endStr, 'Asia/Manila');
        if ($now->lt($closingTime)) {
            continue;
        }

        $campusLabel = $campusKey === 'antipolo' ? 'Antipolo Campus Clinic' : 'Quezon City Campus Clinic';
        $missedCheckins = \App\Models\Checkin::whereDate('created_at', $today)
            ->whereNull('time_in_at')
            ->whereIn('status', ['pending', 'registered', 'scheduled', 'in_consultation'])
            ->get()
            ->filter(function ($c) use ($campusKey) {
                $isAnti = str_contains(strtolower((string) $c->campus), 'anti');
                return $campusKey === 'antipolo' ? $isAnti : ! $isAnti;
            });

        foreach ($missedCheckins as $checkIn) {
            $checkIn->update(['status' => 'no_show']);
            $appt = \App\Models\Appointment::where('checkin_id', $checkIn->id)->first();
            if ($appt && ! in_array($appt->status, ['completed', 'no_show'], true)) {
                $appt->update(['status' => 'no_show']);
            }

            $email = trim((string) ($checkIn->patient?->email ?: $checkIn->email));
            if ($email !== '') {
                try {
                    $patientName = trim((string) ($checkIn->patient?->full_name ?: $checkIn->full_name ?: 'Patient'));
                    $code = $appt?->appointment_code ?: ('CHK-' . $checkIn->id);
                    $dt = $appt?->scheduled_at ?: ($checkIn->requested_at ?: $checkIn->created_at);
                    $dateStr = $dt ? \App\Support\ClinicTime::formatAppointment($dt, 'M d, Y') : $now->format('M d, Y');
                    $timeStr = $dt ? \App\Support\ClinicTime::formatAppointment($dt, 'g:i A') : $now->format('g:i A');

                    \Illuminate\Support\Facades\Notification::route('mail', $email)->notify(
                        new \App\Notifications\PatientAppointmentNoShowNotification(
                            patientName: $patientName,
                            appointmentCode: $code,
                            appointmentDate: $dateStr,
                            appointmentTime: $timeStr,
                            campusName: $campusLabel,
                            statusUrl: route('patient-check-in.create'),
                            idempotencyKey: "no-show-eod-{$checkIn->id}"
                        )
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('End-of-day No Show email failed', ['error' => $e->getMessage()]);
                }
            }
        }
    }
})->purpose('Notify patients via email if they missed their appointment by the end of clinic hours');

\Illuminate\Support\Facades\Schedule::command('clinic:notify-missed-appointments')->everyFifteenMinutes();