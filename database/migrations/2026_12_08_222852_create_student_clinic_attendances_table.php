<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_clinic_attendances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('patient_id')
                ->constrained('patients', 'id', 'student_attendance_patient_fk');
            $table->foreignId('appointment_id')
                ->nullable()
                ->constrained('appointments', 'id', 'student_attendance_appointment_fk')
                ->nullOnDelete();
            $table->string('visit_type', 24);
            $table->dateTime('time_in_at');
            $table->foreignId('time_in_by_user_id')
                ->nullable()
                ->constrained('users', 'id', 'student_attendance_time_in_user_fk')
                ->nullOnDelete();
            $table->dateTime('time_out_at')->nullable();
            $table->foreignId('time_out_by_user_id')
                ->nullable()
                ->constrained('users', 'id', 'student_attendance_time_out_user_fk')
                ->nullOnDelete();
            $table->dateTime('time_in_corrected_at')->nullable();
            $table->dateTime('time_out_corrected_at')->nullable();
            $table->text('correction_reason')->nullable();
            $table->foreignId('corrected_by_user_id')
                ->nullable()
                ->constrained('users', 'id', 'student_attendance_corrected_user_fk')
                ->nullOnDelete();
            $table->dateTime('corrected_at')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'time_in_at'], 'student_attendance_patient_time_in_index');
            $table->index('time_out_at', 'student_attendance_open_visit_index');
        });
    }

    public function down(): void
    {
        throw new LogicException('Student clinic attendance history must be preserved; use a forward-only migration.');
    }
};
