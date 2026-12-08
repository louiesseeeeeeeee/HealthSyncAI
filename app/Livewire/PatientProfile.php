<?php

namespace App\Livewire;

use App\Livewire\Concerns\AuthorizesClinicStaff;
use App\Models\Patient;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class PatientProfile extends Component
{
    private const VACCINE_CATEGORIES = ['Routine', 'COVID-19', 'Other'];

    private const COVID_BRANDS = [
        'AstraZeneca',
        'Johnson & Johnson',
        'Moderna',
        'Novavax',
        'Pfizer-BioNTech',
        'Sinovac/CoronaVac',
        'Other',
    ];

    private const OTHER_VACCINE_TYPES = [
        'Hepatitis B',
        'Influenza',
        'MMR',
        'Tetanus',
        'Varicella',
        'Other',
    ];

    use AuthorizesClinicStaff;

    public Patient $patient;

    public string $vaccineCategory = '';

    public string $vaccineCovidBrand = '';

    public string $vaccineOtherType = '';

    public string $vaccineName = '';

    public string $vaccineDose = '';

    public string $vaccineAdministeredAt = '';

    public string $vaccineLotNumber = '';

    public string $vaccineNotes = '';

    public string $referralDestination = '';

    public string $referralSpecialty = '';

    public string $referralReason = '';

    public string $referralDate = '';

    public string $referralNotes = '';

    public string $consentType = '';

    public string $consentStatus = 'granted';

    public string $consentRecordedAt = '';

    public string $consentNotes = '';

    public function mount(Patient $patient): void
    {
        $this->patient = $patient;
        $this->vaccineAdministeredAt = ClinicTime::today()->toDateString();
        $this->referralDate = ClinicTime::today()->toDateString();
        $this->consentRecordedAt = ClinicTime::now()->format('Y-m-d\TH:i');
    }

    public function recordVaccination(): void
    {
        $validated = $this->validate([
            'vaccineCategory' => ['required', Rule::in(self::VACCINE_CATEGORIES)],
            'vaccineCovidBrand' => [
                'exclude_unless:vaccineCategory,COVID-19',
                'required',
                Rule::in(self::COVID_BRANDS),
            ],
            'vaccineOtherType' => [
                'exclude_unless:vaccineCategory,Other',
                'required',
                Rule::in(self::OTHER_VACCINE_TYPES),
            ],
            'vaccineName' => ['required', 'string', 'max:150'],
            'vaccineDose' => ['nullable', 'string', 'max:100'],
            'vaccineAdministeredAt' => ['required', 'date', 'before_or_equal:'.ClinicTime::today()->toDateString()],
            'vaccineLotNumber' => ['nullable', 'string', 'max:100'],
            'vaccineNotes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->patient->vaccinations()->create([
            'vaccine_name' => $validated['vaccineName'],
            'vaccine_category' => $validated['vaccineCategory'],
            'covid_brand' => $validated['vaccineCovidBrand'] ?? null,
            'other_vaccine_type' => $validated['vaccineOtherType'] ?? null,
            'dose' => $validated['vaccineDose'] ?: null,
            'administered_at' => $validated['vaccineAdministeredAt'],
            'administered_by' => auth()->user()->name,
            'lot_number' => $validated['vaccineLotNumber'] ?: null,
            'notes' => $validated['vaccineNotes'] ?: null,
            'recorded_by_user_id' => auth()->id(),
        ]);

        session()->flash('status', 'Vaccination record was added.');
        $this->resetVaccinationForm();
    }

    public function recordReferral(): void
    {
        $validated = $this->validate([
            'referralDestination' => ['required', 'string', 'max:150'],
            'referralSpecialty' => ['nullable', 'string', 'max:150'],
            'referralReason' => ['nullable', 'string', 'max:5000'],
            'referralDate' => ['required', 'date', 'before_or_equal:'.ClinicTime::today()->toDateString()],
            'referralNotes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->patient->referrals()->create([
            'referred_to' => trim($validated['referralDestination']),
            'specialty' => filled($validated['referralSpecialty']) ? trim($validated['referralSpecialty']) : null,
            'reason' => filled($validated['referralReason']) ? trim($validated['referralReason']) : null,
            'referred_at' => $validated['referralDate'],
            'status' => 'referred',
            'notes' => filled($validated['referralNotes']) ? trim($validated['referralNotes']) : null,
            'recorded_by_user_id' => auth()->id(),
        ]);

        session()->flash('status', 'Patient referral was recorded.');
        $this->resetReferralForm();
    }

    public function recordConsent(): void
    {
        $validated = $this->validate([
            'consentType' => ['required', Rule::in([
                'Treatment',
                'Privacy notice',
                'Telehealth',
                'Release of information',
                'Other',
            ])],
            'consentStatus' => ['required', Rule::in(['granted', 'declined', 'revoked'])],
            'consentRecordedAt' => ['required', 'date'],
            'consentNotes' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->patient->consents()->create([
            'consent_type' => $validated['consentType'],
            'status' => $validated['consentStatus'],
            'recorded_at' => $validated['consentRecordedAt'],
            'recorded_by_user_id' => auth()->id(),
            'notes' => $validated['consentNotes'] ?: null,
        ]);

        session()->flash('status', 'Consent decision was recorded.');
        $this->resetConsentForm();
    }

    public function render(): View
    {
        $profilePatient = Patient::query()
            ->with([
                'identity',
                'vaccinations' => fn ($query) => $query->orderByDesc('administered_at')->orderByDesc('id'),
                'vaccinations.recordedBy',
                'referrals' => fn ($query) => $query->orderByDesc('referred_at')->orderByDesc('id'),
                'referrals.recordedBy',
                'consents' => fn ($query) => $query->orderByDesc('recorded_at')->orderByDesc('id'),
                'consents.recordedBy',
            ])
            ->withCount(['appointments', 'medicalRecords'])
            ->findOrFail($this->patient->getKey());

        return view('livewire.patient-profile', [
            'profilePatient' => $profilePatient,
            'vaccineCategories' => self::VACCINE_CATEGORIES,
            'covidBrands' => self::COVID_BRANDS,
            'otherVaccineTypes' => self::OTHER_VACCINE_TYPES,
        ]);
    }

    private function resetVaccinationForm(): void
    {
        $this->reset(
            'vaccineCategory',
            'vaccineCovidBrand',
            'vaccineOtherType',
            'vaccineName',
            'vaccineDose',
            'vaccineLotNumber',
            'vaccineNotes',
        );
        $this->vaccineAdministeredAt = ClinicTime::today()->toDateString();
        $this->resetValidation();
    }

    private function resetReferralForm(): void
    {
        $this->reset('referralDestination', 'referralSpecialty', 'referralReason', 'referralNotes');
        $this->referralDate = ClinicTime::today()->toDateString();
        $this->resetValidation();
    }

    private function resetConsentForm(): void
    {
        $this->reset('consentType', 'consentNotes');
        $this->consentStatus = 'granted';
        $this->consentRecordedAt = ClinicTime::now()->format('Y-m-d\TH:i');
        $this->resetValidation();
    }
}
