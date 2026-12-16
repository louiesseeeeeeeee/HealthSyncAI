<?php

namespace App\Services;

use App\Models\CheckIn;
use App\Support\ClinicTime;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DailyQueueNumberAllocator
{
    public function nextNumber(string $clinicDate, string $campus = 'qc'): int
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement('PRAGMA busy_timeout = 5000');
        }

        $normalizedCampus = strtolower(trim($campus)) ?: 'qc';

        if (DB::transactionLevel() === 0) {
            return DB::transaction(
                fn (): int => $this->incrementWithinTransaction($clinicDate, $normalizedCampus),
                5,
            );
        }

        return $this->incrementWithinTransaction($clinicDate, $normalizedCampus);
    }

    private function incrementWithinTransaction(string $clinicDate, string $campus): int
    {
        DB::table('daily_queue_counters')->insertOrIgnore([
            'clinic_date' => $clinicDate,
            'campus' => $campus,
            'last_number' => 0,
        ]);

        $counter = DB::table('daily_queue_counters')
            ->where('clinic_date', $clinicDate)
            ->where('campus', $campus)
            ->lockForUpdate()
            ->first();

        if ($counter === null) {
            throw new RuntimeException('Unable to lock the daily queue counter.');
        }

        $highestExistingNumber = ClinicTime::whereBusinessDate(
            CheckIn::query()->where('campus', $campus),
            'check_in_date',
            $clinicDate,
        )
            ->whereNotNull('queue_number')
            ->max('queue_number');
        $nextNumber = max((int) $counter->last_number, (int) $highestExistingNumber) + 1;

        DB::table('daily_queue_counters')
            ->where('clinic_date', $clinicDate)
            ->where('campus', $campus)
            ->update(['last_number' => $nextNumber]);

        return $nextNumber;
    }
}
