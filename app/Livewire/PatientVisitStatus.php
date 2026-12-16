<?php

namespace App\Livewire;

use App\Models\CheckIn;
use App\Services\PatientAppointmentAccess;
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
        $verified = app(PatientAppointmentAccess::class)->isVerified('check_in', $this->checkInId);
        $checkIn = $verified
            ? CheckIn::withoutGlobalScopes()->with(['appointment' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($this->checkInId)
            : null;

        return view('livewire.patient-visit-status', [
            'verified' => $verified,
            'checkIn' => $checkIn,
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
