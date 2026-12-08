<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_providers', function (Blueprint $table) {
            $table->string('duty_status', 32)->default('unavailable');
            $table->dateTime('duty_status_changed_at')->nullable();
            $table->index(['duty_status', 'is_active'], 'clinic_providers_duty_status_active_index');
        });

        Schema::create('provider_duty_status_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('clinic_provider_id')
                ->constrained('clinic_providers', 'id', 'provider_duty_events_provider_fk');
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users', 'id', 'provider_duty_events_actor_fk')
                ->nullOnDelete();
            $table->string('previous_status', 32)->nullable();
            $table->string('new_status', 32);
            $table->string('source', 32);
            $table->text('reason')->nullable();
            $table->unsignedInteger('conflicting_appointments_count')->default(0);
            $table->timestamps();
            $table->index(['clinic_provider_id', 'created_at'], 'provider_duty_events_provider_created_index');
        });

        Schema::create('provider_duty_conflicts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_id')
                ->unique('provider_duty_conflicts_appointment_unique')
                ->constrained('appointments', 'id', 'provider_duty_conflicts_appointment_fk');
            $table->foreignId('clinic_provider_id')
                ->constrained('clinic_providers', 'id', 'provider_duty_conflicts_provider_fk');
            $table->foreignId('provider_duty_status_event_id')
                ->constrained('provider_duty_status_events', 'id', 'provider_duty_conflicts_event_fk');
            $table->dateTime('flagged_at');
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')
                ->nullable()
                ->constrained('users', 'id', 'provider_duty_conflicts_reviewer_fk')
                ->nullOnDelete();
            $table->timestamps();
            $table->index(['reviewed_at', 'flagged_at'], 'provider_duty_conflicts_reviewed_flagged_index');
        });
    }

    public function down(): void
    {
        throw new LogicException('Provider duty-status audit and appointment conflicts must be preserved; use a forward-only migration.');
    }
};
