<?php

namespace App\Livewire;

use App\Models\CheckIn;
use App\Services\PatientAppointmentAccess;
use App\Support\ClinicTime;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PatientVisitStatus extends Component
{
    #[Locked]
    public int $checkInId;

    public function mount(int $checkInId): void
    {
        $this->checkInId = $checkInId;
    }

    public function render(): View
    {
        $checkTmp = CheckIn::withoutGlobalScopes()->with(['patient.identity'])->find($this->checkInId);
        $cardTmp = is_array($checkTmp?->health_examination_card) ? $checkTmp->health_examination_card : [];
        $verified = ! empty($cardTmp['email_verified_at']) || ($checkTmp?->patient?->identity?->identity_verified_at !== null) || app(PatientAppointmentAccess::class)->isVerified('check_in', $this->checkInId);

        $checkIn = $verified ? CheckIn::withoutGlobalScopes()->with(['appointment' => fn ($q) => $q->withoutGlobalScopes(), 'patient' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($this->checkInId) : null;
        $liveQueue = null;

        if ($checkIn !== null) {
            $campus = strtoupper(trim((string) ($checkIn->campus ?? ($checkIn->patient?->campus ?? 'QC'))));
            $targetDt = $checkIn->scheduled_at ?? $checkIn->requested_at ?? $checkIn->created_at ?? ClinicTime::now();
            $targetDate = Carbon::parse($targetDt)->timezone('Asia/Manila')->toDateString();

            $activeForDate = CheckIn::withoutGlobalScopes()
                ->where('campus', $campus)
                ->whereIn('status', ['registered', 'in_consultation', 'scheduled', 'pending', 'completed'])
                ->where(function ($q) use ($targetDate) {
                    $q->whereDate('scheduled_at', $targetDate)
                        ->orWhere(function ($q2) use ($targetDate) {
                            $q2->whereNull('scheduled_at')->whereDate('requested_at', $targetDate);
                        })
                        ->orWhere(function ($q3) use ($targetDate) {
                            $q3->whereNull('scheduled_at')->whereNull('requested_at')->whereDate('created_at', $targetDate);
                        });
                })
                ->orderByRaw('COALESCE(scheduled_at, requested_at, created_at) ASC')
                ->orderBy('id', 'ASC')
                ->get();

            $serving = $activeForDate->firstWhere('status', 'in_consultation') ?? $activeForDate->firstWhere('status', 'registered');
            $waiting = $activeForDate->whereIn('status', ['registered', 'in_consultation', 'scheduled', 'pending'])->values();
            $idx = $waiting->search(fn ($c) => (int) $c->id === (int) $checkIn->id);
            $ahead = $idx !== false ? $idx : $waiting->where('id', '<', $checkIn->id)->count();
            $rankPos = $idx !== false ? ($idx + 1) : ($ahead + 1);
            $ordinal = match ($rankPos % 100) {
                11, 12, 13 => $rankPos . 'th',
                default => match ($rankPos % 10) {
                    1 => $rankPos . 'st',
                    2 => $rankPos . 'nd',
                    3 => $rankPos . 'rd',
                    default => $rankPos . 'th',
                },
            };

            $done = $activeForDate->where('status', 'completed');
            $pace = ($done->count() >= 2 && $done->first()?->updated_at && $done->last()?->updated_at && $done->last()->updated_at->gt($done->first()->updated_at))
                ? max(5, min(25, (int) round($done->first()->updated_at->diffInMinutes($done->last()->updated_at) / max(1, $done->count() - 1)))) : 12;
            $waitMins = in_array($checkIn->status, ['in_consultation', 'completed'], true) ? 0 : max(0, $ahead * $pace);
            $myNum = $checkIn->patient?->daily_patient_number ?? "#{$rankPos} ({$ordinal})";
            $srvNum = $serving?->patient?->daily_patient_number ?? ($serving ? ('#' . $serving->id) : 'None yet');

            $liveQueue = [
                'campus' => $campus,
                'my_number' => is_numeric($myNum) ? ('#' . $myNum . " ({$ordinal})") : (string) $myNum,
                'serving_number' => is_numeric($srvNum) ? ('#' . $srvNum) : $srvNum,
                'ahead_count' => $ahead,
                'estimated_wait' => $waitMins,
                'ai_insight' => match ($checkIn->status) {
                    'in_consultation' => 'It is your turn now! Please proceed directly to the clinic consultation area with your face mask on.',
                    'completed' => 'Your consultation has been completed. Thank you for visiting WCC Clinic.',
                    default => ($ahead === 0
                        ? "You are currently 1st in line for {$targetDate}. Always wear a face mask when entering the clinic. Note: Your queue position is based on your scheduled appointment time and is not constant—it adjusts automatically if earlier bookings or urgent walk-ins are accommodated. You can also view your official live queue anytime via the link sent to your email."
                        : "There are {$ahead} patient(s) scheduled ahead of you (you are currently {$ordinal} in queue for {$targetDate}). Always wear a face mask when entering the clinic. Note: Your queue position is based on your scheduled appointment time and is not constant—it updates automatically if earlier bookings or urgent walk-ins are accommodated. You can also view your official live queue anytime via the link sent to your email."),
                },
                'updated_at' => ClinicTime::now()->format('g:i A'),
            ];
        }

        return view('livewire.patient-visit-status', [
            'verified' => $verified,
            'checkIn' => $checkIn,
            'liveQueue' => $liveQueue,
            'liveQueueUrl' => $verified ? app(PatientAppointmentAccess::class)->verifiedRoute('check_in', $this->checkInId) : null,
            'statusMessage' => $checkIn === null ? null : match ($checkIn->status) {
                'pending' => 'Your request is being reviewed by clinic staff.',
                'rejected' => 'Your request was not accepted. Please contact the clinic if you need help.',
                'scheduled' => 'Your appointment is confirmed.',
                'completed' => 'Your clinic visit has been completed.',
                'registered', 'in_consultation' => 'Your clinic visit is in progress. Please follow instructions from clinic staff.',
                'cancelled' => 'This appointment is no longer active. Please contact the clinic if you need help.',
                default => 'Your request has been reviewed. Please contact clinic staff if you need assistance.',
            },
        ]);
    }
}
