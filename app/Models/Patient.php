<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    
    use BelongsToCampus;
/** @use HasFactory<PatientFactory> */
    use HasFactory;

    use SoftDeletes;

        protected $fillable = [
        'patient_number',
        'campus',
        'status',
        // Student Header Info on WCC Card
        'first_name',
        'middle_name',
        'last_name',
        'date_of_birth',
        'gender',
        'phone',
        'email',
        'address',
        // Emergency Contact on WCC Card ("IN CASE OF EMERGENCY, PLS. NOTIFY")
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_phone',
        // Core Health Summary & Full WCC Form Checklists (Family, Personal, Social, Lab, Immunization)
        'blood_type',
        'allergies',
        'medical_history',
        'family_history',
        'health_examination_card',
        // System Soft-Delete Audit Fields
        'deletion_reason',
        'deleted_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'health_examination_card' => 'array',
        ];
    }

    public static function resolveCampusCode(?string $campus = null): string
    {
        $raw = strtoupper(trim((string) ($campus ?: (auth()->user()?->campus ?? 'QC'))));
        return str_starts_with($raw, 'A') ? 'AC' : 'QC';
    }

    public static function generatePatientNumber(?string $campus = null, bool $isEmergency = false): string
    {
        $campusCode = static::resolveCampusCode($campus);
        $datePart = now('Asia/Manila')->format('Ymd');
        $prefix = "PAT{$campusCode}-{$datePart}-" . ($isEmergency ? 'EU' : '');

        $patNums = \Illuminate\Support\Facades\DB::table('patients')
            ->where('patient_number', 'like', $prefix . '%')
            ->pluck('patient_number');

        $ciNums = \Illuminate\Support\Facades\Schema::hasTable('check_ins')
            ? \Illuminate\Support\Facades\DB::table('check_ins')
                ->where('identity_number', 'like', $prefix . '%')
                ->pluck('identity_number')
            : collect();

        $pastMatches = [];
        $pastTexts = \Illuminate\Support\Facades\DB::table('patients')
            ->where('remarks', 'like', '%' . $prefix . '%')
            ->pluck('remarks');
        foreach ($pastTexts as $txt) {
            if (is_string($txt) && preg_match_all('/' . preg_quote($prefix, '/') . '(\d{4})/', $txt, $m)) {
                foreach ($m[1] as $digits) {
                    $pastMatches[] = $prefix . $digits;
                }
            }
        }

        $maxSeq = 0;
        foreach ($patNums->concat($ciNums)->concat($pastMatches) as $code) {
            if (is_string($code) && str_starts_with($code, $prefix)) {
                $suffix = substr($code, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }
        }

        return $prefix . str_pad((string) ($maxSeq + 1), 4, '0', STR_PAD_LEFT);
    }

    protected static function booted(): void
    {
        static::creating(function (Patient $patient): void {
            $num = trim((string) ($patient->patient_number ?? ''));
            if ($num === '' || preg_match('/^PAT-[A-Z0-9]{6,}$/i', $num)) {
                $isEmergency = str_contains(strtolower((string) ($patient->status ?? '')), 'emergency')
                    || str_contains(strtolower((string) ($patient->status ?? '')), 'urgent');
                $patient->patient_number = static::generatePatientNumber($patient->campus, $isEmergency);
            }
        });
    }

    public function issueVisitPatientNumber(?string $campus = null, bool $isEmergency = false): string
    {
        $newNum = static::generatePatientNumber($campus ?: $this->campus, $isEmergency);
        $oldNum = trim((string) ($this->patient_number ?? ''));
        $card = is_array($this->health_examination_card) ? $this->health_examination_card : [];
        $past = is_array($card['past_patient_numbers'] ?? null) ? $card['past_patient_numbers'] : [];
        if ($oldNum !== '' && $oldNum !== $newNum && ! in_array($oldNum, $past, true)) {
            $past[] = $oldNum;
        }
        $card['past_patient_numbers'] = $past;

        $remarks = (string) ($this->remarks ?? '');
        if ($oldNum !== '' && ! str_contains($remarks, $oldNum)) {
            $remarks = trim($remarks . "\nPrior Visit ID: " . $oldNum);
        }

        $this->forceFill([
            'patient_number' => $newNum,
            'health_examination_card' => $card,
            'remarks' => $remarks,
            'status' => $isEmergency ? 'emergency' : ($this->status ?: 'active'),
        ])->save();

        return $newNum;
    }

    public function getFullNameAttribute(): string
    {
        return implode(' ', array_filter([
            trim((string) $this->first_name),
            trim((string) $this->middle_name),
            trim((string) $this->last_name),
        ], fn (string $name): bool => $name !== ''));
    }

    public function scopeMatchingIdentity(
        Builder $query,
        string $firstName,
        ?string $middleName,
        string $lastName,
        string $dateOfBirth,
    ): void {
        $query
            ->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower(trim($firstName))])
            ->where(function (Builder $query) use ($middleName): void {
                if (filled($middleName)) {
                    $query
                        ->whereRaw('LOWER(TRIM(middle_name)) = ?', [mb_strtolower(trim($middleName))])
                        ->orWhereNull('middle_name')
                        ->orWhere('middle_name', '');
                } else {
                    $query->whereNull('middle_name')->orWhere('middle_name', '');
                }
            })
            ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim($lastName))])
            ->whereDate('date_of_birth', $dateOfBirth);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function medicalRecords(): HasMany
    {
        return $this->hasMany(MedicalRecord::class);
    }

    public function latestMedicalRecord(): HasOne
    {
        return $this->hasOne(MedicalRecord::class)->latestOfMany('recorded_at');
    }

    public function labOrders(): HasMany
    {
        return $this->hasMany(LabOrder::class);
    }

    public function vaccinations(): HasMany
    {
        return $this->hasMany(PatientVaccination::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(PatientReferral::class);
    }

    public function consents(): HasMany
    {
        return $this->hasMany(PatientConsent::class);
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(CheckIn::class);
    }

    public function appendCheckInSymptomSummary(CheckIn $checkIn): void
    {
        if ($checkIn->patient_id !== $this->id || blank($checkIn->symptom_summary)) {
            return;
        }

        $marker = "[Check-in #{$checkIn->id}]";
        $remarks = (string) $this->remarks;

        if (str_contains($remarks, $marker)) {
            return;
        }

        $entry = $marker."\n".$checkIn->symptom_summary;
        $this->forceFill([
            'remarks' => $remarks === '' ? $entry : $remarks."\n\n".$entry,
        ])->save();
    }

    public function identity(): HasOne
    {
        return $this->hasOne(PatientIdentity::class);
    }

    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class);
    }
}
