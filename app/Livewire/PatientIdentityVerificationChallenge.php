<?php

namespace App\Livewire;

use App\Services\PatientAppointmentAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class PatientIdentityVerificationChallenge extends Component
{
    #[Locked]
    public string $subjectType;

    #[Locked]
    public int $subjectId;

    public string $verificationCode = '';

    public bool $codeSent = false;

    public function mount(string $subjectType, int $subjectId): void
    {
        abort_unless(in_array($subjectType, ['patient', 'check_in', 'appointment'], true), 404);

        $this->subjectType = $subjectType;
        $this->subjectId = $subjectId;
    }

    public function sendCode(PatientAppointmentAccess $access): void
    {
        if (! $access->sendCode($this->subjectType, $this->subjectId)) {
            $this->addError('verificationCode', 'A code could not be sent right now. Please try again later or contact the clinic.');

            return;
        }

        $this->codeSent = true;
        $this->verificationCode = '';
        $this->resetValidation();
    }

    public function verifyCode(PatientAppointmentAccess $access): void
    {
        $validated = $this->validate([
            'verificationCode' => ['required', 'digits:6'],
        ]);

        if (! $access->verifyCode($this->subjectType, $this->subjectId, $validated['verificationCode'])) {
            $this->addError('verificationCode', 'That code is invalid or expired. Request a new code and try again.');

            return;
        }

        $this->redirect(
            $access->verifiedRoute($this->subjectType, $this->subjectId),
            navigate: false,
        );
    }

    public function render(): View
    {
        return view('livewire.patient-identity-verification-challenge');
    }
}
