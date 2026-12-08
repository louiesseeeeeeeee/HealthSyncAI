<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('clinic_providers')) {
            Schema::create('clinic_providers', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('provider_type')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['provider_type', 'is_active']);
            });
        }

        $this->assertColumns('clinic_providers', [
            'id',
            'name',
            'provider_type',
            'is_active',
            'created_by_user_id',
            'created_at',
            'updated_at',
        ]);

        if (! Schema::hasTable('provider_schedules')) {
            Schema::create('provider_schedules', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('clinic_provider_id')->constrained()->cascadeOnDelete();
                $table->date('scheduled_date');
                $table->time('start_time');
                $table->time('end_time');
                $table->string('availability_status')->default('available');
                $table->string('reason')->nullable();
                $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['scheduled_date', 'availability_status']);
            });
        }

        $this->assertColumns('provider_schedules', [
            'id',
            'clinic_provider_id',
            'scheduled_date',
            'start_time',
            'end_time',
            'availability_status',
            'reason',
            'created_by_user_id',
            'updated_by_user_id',
            'created_at',
            'updated_at',
        ]);

        if (! Schema::hasTable('student_medical_schedule_reservations')) {
            Schema::create('student_medical_schedule_reservations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('student_profile_id')->constrained()->cascadeOnDelete();
                $table->foreignId('clinic_provider_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('student_medical_import_batch_id')->nullable();
                $table->dateTime('scheduled_at');
                $table->string('status')->default('reserved');
                $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['scheduled_at', 'status']);
                $table->index(['clinic_provider_id', 'scheduled_at']);
            });
        }

        $this->assertColumns('student_medical_schedule_reservations', [
            'id',
            'student_profile_id',
            'clinic_provider_id',
            'student_medical_import_batch_id',
            'scheduled_at',
            'status',
            'assigned_by_user_id',
            'created_at',
            'updated_at',
        ]);

        if (Schema::hasTable('appointments') && ! Schema::hasColumn('appointments', 'clinic_provider_id')) {
            Schema::table('appointments', function (Blueprint $table): void {
                $table->foreignId('clinic_provider_id')
                    ->nullable()
                    ->constrained('clinic_providers')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Provider schedules and student reservation history must be preserved; use a forward-only migration.');
    }

    /**
     * @param  list<string>  $requiredColumns
     */
    private function assertColumns(string $table, array $requiredColumns): void
    {
        $missingColumns = array_values(array_filter(
            $requiredColumns,
            fn (string $column): bool => ! Schema::hasColumn($table, $column),
        ));

        if ($missingColumns !== []) {
            throw new RuntimeException("The existing {$table} table is missing required MAIN columns: ".implode(', ', $missingColumns));
        }
    }
};
