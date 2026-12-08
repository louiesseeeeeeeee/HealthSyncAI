<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\ClinicProvider;
use App\Models\ProviderDutyConflict;
use App\Models\ProviderDutyStatusEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderDutyConflict>
 */
class ProviderDutyConflictFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'appointment_id' => Appointment::factory(),
            'clinic_provider_id' => ClinicProvider::factory(),
            'provider_duty_status_event_id' => ProviderDutyStatusEvent::factory(),
            'flagged_at' => now(),
            'reviewed_at' => null,
            'reviewed_by_user_id' => null,
        ];
    }
}
