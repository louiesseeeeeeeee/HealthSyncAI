<?php

namespace Database\Factories;

use App\Models\ClinicProvider;
use App\Models\ProviderDutyStatusEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderDutyStatusEvent>
 */
class ProviderDutyStatusEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clinic_provider_id' => ClinicProvider::factory(),
            'actor_user_id' => User::factory(),
            'previous_status' => null,
            'new_status' => ClinicProvider::DUTY_UNAVAILABLE,
            'source' => ProviderDutyStatusEvent::SOURCE_PROVIDER,
            'reason' => null,
            'conflicting_appointments_count' => 0,
        ];
    }
}
