<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_attendance_correction_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_clinic_attendance_id')
                ->constrained('student_clinic_attendances', 'id', 'student_attendance_corrections_attendance_fk');
            $table->dateTime('time_in_before');
            $table->dateTime('time_out_before')->nullable();
            $table->dateTime('time_in_after');
            $table->dateTime('time_out_after')->nullable();
            $table->text('reason');
            $table->foreignId('corrected_by_user_id')
                ->nullable()
                ->constrained('users', 'id', 'student_attendance_corrections_user_fk')
                ->nullOnDelete();
            $table->dateTime('corrected_at');
            $table->timestamps();
            $table->index(
                ['student_clinic_attendance_id', 'corrected_at'],
                'student_attendance_corrections_history_index',
            );
        });

        DB::table('student_clinic_attendances')
            ->whereNotNull('corrected_at')
            ->orderBy('id')
            ->chunkById(100, function ($attendances): void {
                foreach ($attendances as $attendance) {
                    if ($attendance->correction_reason === null) {
                        continue;
                    }

                    DB::table('student_attendance_correction_histories')->insert([
                        'student_clinic_attendance_id' => $attendance->id,
                        'time_in_before' => $attendance->time_in_at,
                        'time_out_before' => $attendance->time_out_at,
                        'time_in_after' => $attendance->time_in_corrected_at ?? $attendance->time_in_at,
                        'time_out_after' => $attendance->time_out_corrected_at ?? $attendance->time_out_at,
                        'reason' => $attendance->correction_reason,
                        'corrected_by_user_id' => $attendance->corrected_by_user_id,
                        'corrected_at' => $attendance->corrected_at,
                        'created_at' => $attendance->corrected_at,
                        'updated_at' => $attendance->corrected_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        throw new LogicException('Student attendance correction history must be preserved; use a forward-only migration.');
    }
};
