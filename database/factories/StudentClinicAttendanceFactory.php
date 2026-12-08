<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\StudentClinicAttendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentClinicAttendance>
 */
class StudentClinicAttendanceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'appointment_id' => null,
            'visit_type' => StudentClinicAttendance::VISIT_WALK_IN,
            'time_in_at' => now(),
            'time_in_by_user_id' => User::factory(),
            'time_out_at' => null,
            'time_out_by_user_id' => null,
        ];
    }

    public function appointment(Appointment $appointment): static
    {
        return $this->state(fn (): array => [
            'patient_id' => $appointment->patient_id,
            'appointment_id' => $appointment->id,
            'visit_type' => StudentClinicAttendance::VISIT_APPOINTMENT,
        ]);
    }
}
