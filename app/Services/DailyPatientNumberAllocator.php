<?php

namespace App\Services;

use App\Exceptions\DailyPatientNumberLimitReached;
use App\Models\Patient;
use App\Support\ClinicTime;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DailyPatientNumberAllocator
{
    private const MAX_DAILY_SEQUENCE = 9999;

    public function nextNumber(string $campus = 'qc', ?string $visitDate = null): string
    {
        if ($visitDate === null || $visitDate === \App\Support\ClinicTime::today()->toDateString()) {
            return \App\Models\Patient::generatePatientNumber($campus, false);
        }

        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 5000');
        }

        $branchCode = $this->branchCodeFor($campus);
        $registrationDate = $visitDate ?? ClinicTime::today()->toDateString();

        if (DB::transactionLevel() === 0) {
            return DB::transaction(
                fn (): string => $this->nextNumberWithinTransaction($branchCode, $registrationDate),
                5,
            );
        }

        return $this->nextNumberWithinTransaction($branchCode, $registrationDate);
    }

    public function branchCodeFor(string $campus): string
    {
        return match (strtolower(trim($campus))) {
            'antipolo', 'ant', 'ac' => 'AC',
            default => 'QC',
        };
    }
    public function formatForVisit(string $campus, string $visitDate, int $queueNumber): string
    {
        $branchCode = $this->branchCodeFor($campus);
        $dateSegment = ClinicTime::parseAppointment($visitDate)->format('Ymd');

        return sprintf('PAT%s-%s-%04d', $branchCode, $dateSegment, $queueNumber);
    }

    private function nextNumberWithinTransaction(string $branchCode, string $registrationDate): string
    {
        DB::table('daily_patient_number_counters')->insertOrIgnore([
            'branch_code' => $branchCode,
            'registration_date' => $registrationDate,
            'last_sequence' => 0,
        ]);

        $counter = DB::table('daily_patient_number_counters')
            ->where('branch_code', $branchCode)
            ->where('registration_date', $registrationDate)
            ->lockForUpdate()
            ->first();

        if ($counter === null) {
            throw new RuntimeException('Unable to lock the daily patient number counter.');
        }

        $dateSegment = ClinicTime::parseAppointment($registrationDate)->format('Ymd');
        $prefix = 'PAT'.$branchCode.'-'.$dateSegment;
        $highestExistingSequence = Patient::withTrashed()
            ->where('patient_number', 'like', $prefix.'-%')
            ->pluck('patient_number')
            ->reduce(function (int $highestSequence, string $patientNumber) use ($prefix): int {
                if (preg_match('/^'.preg_quote($prefix, '/').'-([0-9]+)$/i', $patientNumber, $matches) !== 1) {
                    return $highestSequence;
                }

                return max($highestSequence, (int) $matches[1]);
            }, 0);

        $nextSequence = max((int) $counter->last_sequence, $highestExistingSequence) + 1;

        if ($nextSequence > self::MAX_DAILY_SEQUENCE) {
            throw new DailyPatientNumberLimitReached;
        }

        DB::table('daily_patient_number_counters')
            ->where('branch_code', $branchCode)
            ->where('registration_date', $registrationDate)
            ->update(['last_sequence' => $nextSequence]);

        return sprintf('PAT%s-%s-%04d', $branchCode, $dateSegment, $nextSequence);
    }
}
