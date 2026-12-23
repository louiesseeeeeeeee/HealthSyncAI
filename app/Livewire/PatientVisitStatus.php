<?php
namespace App\Livewire;

use App\Models\CheckIn;
use App\Services\PatientAppointmentAccess;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PatientVisitStatus extends Component
{
    #[Locked]
    public int $checkInId;

    public function mount(int $checkInId): void { $this->checkInId = $checkInId; }

    public function render(): View
    {
        $checkTmp = Checkin::withoutGlobalScopes()->with(['patient.identity'])->find($this->checkInId);
        $cardTmp = is_array($checkTmp?->health_examination_card) ? $checkTmp->health_examination_card : [];
        $idVerifiedByEmail = $checkTmp?->email ? \App\Models\PatientIdentity::withoutGlobalScopes()->whereRaw('LOWER(TRIM(email)) = ?', [strtolower(trim((string) $checkTmp->email))])->whereNotNull('identity_verified_at')->exists() : false;
        $verified = ! empty($cardTmp['email_verified_at']) || ($checkTmp?->patient?->identity?->identity_verified_at !== null) || $idVerifiedByEmail || app(PatientAppointmentAccess::class)->isVerified('check_in', $this->checkInId);
        $checkIn = $verified ? CheckIn::withoutGlobalScopes()->with(['appointment' => fn ($q) => $q->withoutGlobalScopes(), 'patient' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($this->checkInId) : null;
        $liveQueue = null;
        if ($checkIn !== null) {
            $campus = strtoupper(trim((string) ($checkIn->campus ?? ($checkIn->patient?->campus ?? 'QC'))));
            $activeToday = ClinicTime::whereBusinessDate(CheckIn::withoutGlobalScopes()->where('campus', $campus), 'created_at', ClinicTime::today()->toDateString())
                ->whereIn('status', ['registered', 'in_consultation', 'scheduled', 'pending', 'completed'])->orderBy('id')->get();
            $serving = $activeToday->firstWhere('status', 'in_consultation') ?? $activeToday->where('status', 'registered')->first();
            $waiting = $activeToday->whereIn('status', ['registered', 'in_consultation'])->values();
            $idx = $waiting->search(fn ($r) => (int) $r->id === (int) $checkIn->id);
            $ahead = $idx !== false ? $idx : $waiting->where('id', '<', $checkIn->id)->count();
            $done = $activeToday->where('status', 'completed');
            $pace = ($done->count() >= 2 && $done->first()->updated_at && $done->last()->updated_at && $done->last()->updated_at->gt($done->first()->updated_at))
                ? max(5, min(25, (int) round($done->first()->updated_at->diffInMinutes($done->last()->updated_at) / max(1, $done->count() - 1)))) : 12;
            $waitMins = in_array($checkIn->status, ['in_consultation', 'completed'], true) ? 0 : max(0, $ahead * $pace);
            $myNum = $checkIn->patient?->daily_patient_number ?? ($idx !== false ? ($idx + 1) : null);
            $srvNum = $serving?->patient?->daily_patient_number ?? ($serving ? ('#' . $serving->id) : 'None yet');
            $liveQueue = [
                'campus' => $campus,
                'my_number' => $myNum ? ('#' . $myNum) : 'Pending #',
                'serving_number' => is_numeric($srvNum) ? ('#' . $srvNum) : $srvNum,
                'ahead_count' => $ahead,
                'estimated_wait' => $waitMins,
                'ai_insight' => match ($checkIn->status) {
                    'in_consultation' => 'It is your turn now! Please proceed directly to the clinic consultation area.',
                    'completed' => 'Your consultation has been completed. Thank you for visiting WCC Clinic.',
                    'registered' => $ahead === 0 ? 'You are next in line! Please stay near the clinic waiting area with your face mask on.' : "AI Live Estimate: ~{$waitMins} min wait ({$ahead} patient(s) ahead at ~{$pace} min/visit pace).",
                    'scheduled' => 'Your appointment is confirmed. Live queue updates automatically as clinic staff call patients.',
                    default => 'Your request is queued for staff review. Live queue updates automatically once confirmed.',
                },
                'updated_at' => ClinicTime::now()->format('g:i:s A'),
            ];
        }
        return view('livewire.patient-visit-status', [
            'verified' => $verified, 'checkIn' => $checkIn, 'liveQueue' => $liveQueue,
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
