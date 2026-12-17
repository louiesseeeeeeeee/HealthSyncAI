<?php

namespace App\Livewire;

use App\Models\Patient;
use App\Support\ClinicTime;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PatientProfile extends Component
{
    public Patient $patient;

    // Top Paper Header & Emergency Contact
    public string $firstName = '';

    public string $middleName = '';

    public string $lastName = '';

    public string $age = '';
    public string $gender = '';
    public string $civilStatus = '';
    public string $strandCourse = '';
    public string $address = '';
    public string $phone = '';
    public string $email = '';
    public string $emergencyContactName = '';
    public string $emergencyContactRelationship = '';
    public string $emergencyContactPhone = '';
    public string $bloodType = '';
    public string $allergies = '';

    // Front & Back WCC School Health Examination Card (QR-CDMC-020)
    /** @var array<string, mixed> */
    public array $healthCard = [];

    // New Treatment Row Inputs for Back Page (Medical Treatment Record)
    public string $newTreatmentDate = '';
    public string $newTreatmentComplaint = '';
    public string $newTreatmentDone = '';
    public string $newTreatmentRemarks = '';
    public string $newTreatmentAttendedBy = '';

    public function bootAuthorizeHealthCardViewer(): void
    {
        $user = auth()->user();

        abort_unless(
            $user?->hasWorkspaceAccess() && (
                $user->isClinicStaff()
                || $user->isAdmin()
                || $user->isPhysician()
                || ($user->role === 'dentist')
            ),
            403,
        );
    }

    public function mount(Patient $patient): void
    {
        $this->patient = $patient;

        $saved = is_array($patient->health_examination_card) ? $patient->health_examination_card : [];

        $this->age = (string) ($saved['age'] ?? ($patient->date_of_birth ? $patient->date_of_birth->age : ''));
        $this->gender = (string) ($patient->gender ?? ($saved['gender'] ?? ''));
        $this->civilStatus = (string) ($saved['civil_status'] ?? '');
        $this->strandCourse = (string) ($saved['strand_course'] ?? '');
        $this->address = (string) ($patient->address ?? '');
        $this->phone = (string) ($patient->phone ?? '');
        $this->email = (string) ($patient->email ?? '');
        $this->emergencyContactName = (string) ($patient->emergency_contact_name ?? '');
        $this->emergencyContactRelationship = (string) ($patient->emergency_contact_relationship ?? '');
        $this->emergencyContactPhone = (string) ($patient->emergency_contact_phone ?? '');
        $this->bloodType = (string) ($patient->blood_type ?? ($saved['laboratory_examinations']['blood_typing']['result'] ?? ''));
        $this->allergies = (string) ($patient->allergies ?? ($saved['personal_medical_history']['allergies']['details'] ?? ''));

        $defaultCard = [
            'family_history' => [],
            'personal_medical_history' => ['last_hospitalization' => 'None'],
            'social_history' => [
                'smoking' => ['status' => 'N', 'age_started' => '', 'sticks_per_day' => ''],
                'alcohol' => ['status' => 'N', 'frequency' => ''],
            ],
            'laboratory_examinations' => [],
            'immunization_record' => [],
            'nursing_findings' => [],
            'exam_checklist' => [
                'cbc' => ['status' => 'incomplete', 'reason' => ''],
                'drug_test' => ['status' => 'incomplete', 'reason' => ''],
                'urinalysis' => ['status' => 'incomplete', 'reason' => ''],
                'physical_exam' => ['status' => 'incomplete', 'reason' => ''],
                'chest_xray' => ['status' => 'incomplete', 'reason' => ''],
            ],
            'clearance' => [
                'status' => '',
                'recommendations' => '',
                'sports' => '',
                'examined_by' => '',
                'designation' => '',
            ],
            'treatment_records' => [],
        ];

        $this->firstName = (string) ($this->patient->first_name ?? '');
        $this->middleName = (string) ($this->patient->middle_name ?? '');
        $this->lastName = (string) ($this->patient->last_name ?? '');
        $this->healthCard = array_replace_recursive($defaultCard, $saved);
        $this->newTreatmentDate = ClinicTime::today()->toDateString();
        $this->newTreatmentAttendedBy = auth()->user()?->name ?? '';
    }
    public function addTreatmentRow(): void
    {
        $this->validate([
            'newTreatmentDate' => ['required', 'date'],
            'newTreatmentComplaint' => ['required', 'string', 'max:255'],
            'newTreatmentDone' => ['required', 'string', 'max:255'],
            'newTreatmentRemarks' => ['nullable', 'string', 'max:255'],
            'newTreatmentAttendedBy' => ['required', 'string', 'max:150'],
        ]);

        $records = is_array($this->healthCard['treatment_records'] ?? null)
            ? $this->healthCard['treatment_records']
            : [];

        $records[] = [
            'date' => $this->newTreatmentDate,
            'chief_complaint' => trim($this->newTreatmentComplaint),
            'treatment_done' => trim($this->newTreatmentDone),
            'remarks' => trim($this->newTreatmentRemarks),
            'attended_by' => trim($this->newTreatmentAttendedBy),
        ];

        $this->healthCard['treatment_records'] = $records;
        $this->saveHealthExaminationCard();

        $this->newTreatmentComplaint = '';
        $this->newTreatmentDone = '';
        $this->newTreatmentRemarks = '';
        session()->flash('status', 'Medical treatment entry added to the WCC School Health Examination Card.');
    }

    public function removeTreatmentRow(int $index): void
    {
        $records = is_array($this->healthCard['treatment_records'] ?? null)
            ? $this->healthCard['treatment_records']
            : [];

        if (isset($records[$index])) {
            array_splice($records, $index, 1);
            $this->healthCard['treatment_records'] = array_values($records);
            $this->saveHealthExaminationCard();
        }
    }

    public function saveHealthExaminationCard(): void
    {
        $this->age = $this->age !== null ? (string) $this->age : '';
        $this->phone = $this->phone !== null ? (string) $this->phone : '';
        $this->emergencyContactPhone = $this->emergencyContactPhone !== null ? (string) $this->emergencyContactPhone : '';

        $this->validate([
            'firstName' => ['required', 'string', 'max:100'],
            'middleName' => ['nullable', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'age' => ['nullable', 'max:10'],
            'gender' => ['nullable', 'string', 'max:30'],
            'civilStatus' => ['nullable', 'string', 'max:30'],
            'strandCourse' => ['nullable', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'emergencyContactName' => ['nullable', 'string', 'max:150'],
            'emergencyContactRelationship' => ['nullable', 'string', 'max:80'],
            'emergencyContactPhone' => ['nullable', 'string', 'max:30'],
            'bloodType' => ['nullable', 'string', 'max:15'],
            'allergies' => ['nullable', 'string', 'max:1000'],
        ]);

        $cardToSave = $this->healthCard;
        $cardToSave['age'] = trim((string) $this->age);
        $cardToSave['civil_status'] = trim((string) $this->civilStatus);
        $cardToSave['strand_course'] = trim((string) $this->strandCourse);

        $cleanFirst = trim((string) $this->firstName);
        $cleanMiddle = trim((string) $this->middleName) ?: null;
        $cleanLast = trim((string) $this->lastName);

        $newValues = [
            'first_name' => $cleanFirst,
            'middle_name' => $cleanMiddle,
            'last_name' => $cleanLast,
            'gender' => trim((string) $this->gender) ?: $this->patient->gender,
            'address' => trim((string) $this->address) ?: $this->patient->address,
            'phone' => trim((string) $this->phone) ?: $this->patient->phone,
            'emergency_contact_name' => trim((string) $this->emergencyContactName) ?: null,
            'emergency_contact_relationship' => trim((string) $this->emergencyContactRelationship) ?: null,
            'emergency_contact_phone' => trim((string) $this->emergencyContactPhone) ?: null,
            'blood_type' => trim((string) $this->bloodType) ?: null,
            'allergies' => trim((string) $this->allergies) ?: null,
            'health_examination_card' => $cardToSave,
        ];

        $existingCard = is_array($this->patient->health_examination_card) ? $this->patient->health_examination_card : [];
        $oldValues = [
            'first_name' => (string) ($this->patient->first_name ?? ''),
            'middle_name' => ($this->patient->middle_name ?: null),
            'last_name' => (string) ($this->patient->last_name ?? ''),
            'gender' => $this->patient->gender,
            'address' => $this->patient->address,
            'phone' => $this->patient->phone,
            'emergency_contact_name' => $this->patient->emergency_contact_name ?: null,
            'emergency_contact_relationship' => $this->patient->emergency_contact_relationship ?: null,
            'emergency_contact_phone' => $this->patient->emergency_contact_phone ?: null,
            'blood_type' => $this->patient->blood_type ?: null,
            'allergies' => $this->patient->allergies ?: null,
            'health_examination_card' => $existingCard,
        ];

        if (json_encode($oldValues) === json_encode($newValues)) {
            $this->dispatch('toast', type: 'error', title: 'No Changes Made', message: 'No changes were detected on the WCC School Health Examination Card.');
            return;
        }

        $this->patient->update($newValues);
        $this->patient->refresh();
        $this->healthCard = $cardToSave;

        $this->dispatch('toast', type: 'success', title: 'Health Examination Card Saved', message: 'WCC School Health Examination Card (QR-CDMC-020) saved successfully.');
    }
    public function render(): View
    {
        $this->patient->load([
            'identity:id,patient_id,school_id,employee_id,identity_type,program,year_level,department,position,identity_verified_at',
            'checkIns' => fn ($query) => $query->latest('check_in_date')->latest('id')->limit(10),
        ]);

        return view('livewire.patient-profile', [
            'patient' => $this->patient,
            'gradeColumns' => [
                'grade_11' => 'Grade 11',
                'grade_12' => 'Grade 12',
                'college_1' => '1st Year Coll.',
                'college_2' => '2nd Year Coll.',
                'college_3' => '3rd Year Coll.',
                'college_4' => '4th Year Coll.',
            ],
            'findingRows' => [
                'date_of_exam' => 'Date of Examination',
                'height_cm' => 'Height (cm.)',
                'weight_kg' => 'Weight (kg.)',
                'bmi' => 'BMI',
                'bp_rr_hr' => 'BP/RR/HR',
                'temperature' => 'Temperature',
                'lmp_female' => 'LMP (female)',
                'hernia_male' => 'Hernia (male)',
                'vision_r' => 'Vision, R',
                'vision_l' => 'Vision, L',
                'auditory_screening' => 'Auditory Screening',
                'skin_scalp' => 'Skin/Scalp',
                'eyes_ears_nose' => 'Eyes, Ears, Nose',
                'mouth_throat_neck' => 'Mouth, Throat, Neck',
                'lungs_heart' => 'Lungs, Heart',
                'abdomen' => 'Abdomen',
                'musculoskeletal' => 'Musculoskeletal (ROM)',
                'others' => 'Others (specify)',
            ],
        ]);
    }
}
