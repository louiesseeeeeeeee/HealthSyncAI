<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('medical_supplies')) {
            Schema::table('medical_supplies', function (Blueprint $table) {
                if (! Schema::hasColumn('medical_supplies', 'campus')) {
                    $table->string('campus', 20)->default('QC')->after('id');
                }
                if (! Schema::hasColumn('medical_supplies', 'category')) {
                    $table->string('category', 100)->default('General Supply')->after('name');
                }
                if (! Schema::hasColumn('medical_supplies', 'expiration_date')) {
                    $table->date('expiration_date')->nullable()->after('quantity_on_hand');
                }
                if (! Schema::hasColumn('medical_supplies', 'notes')) {
                    $table->text('notes')->nullable()->after('expiration_date');
                }
            });
        }

        if (Schema::hasTable('clinic_providers')) {
            Schema::table('clinic_providers', function (Blueprint $table) {
                if (! Schema::hasColumn('clinic_providers', 'campus')) {
                    $table->string('campus', 20)->default('QC');
                }
                if (! Schema::hasColumn('clinic_providers', 'is_present_in_clinic')) {
                    $table->boolean('is_present_in_clinic')->default(false);
                }
            });
        }

        if (Schema::hasTable('provider_schedules')) {
            Schema::table('provider_schedules', function (Blueprint $table) {
                if (! Schema::hasColumn('provider_schedules', 'campus')) {
                    $table->string('campus', 20)->default('QC');
                }
            });
        }

        foreach (['users', 'patients', 'patient_identities', 'appointments', 'check_ins'] as $tbl) {
            if (Schema::hasTable($tbl) && ! Schema::hasColumn($tbl, 'campus')) {
                Schema::table($tbl, function (Blueprint $table) {
                    $table->string('campus', 20)->default('QC');
                });
            }
        }

        if (Schema::hasTable('check_ins')) {
            Schema::table('check_ins', function (Blueprint $table) {
                foreach ([
                    'age' => fn () => $table->unsignedSmallInteger('age')->nullable(),
                    'civil_status' => fn () => $table->string('civil_status', 40)->nullable(),
                    'strand_course' => fn () => $table->string('strand_course', 120)->nullable(),
                    'emergency_contact_name' => fn () => $table->string('emergency_contact_name', 150)->nullable(),
                    'emergency_contact_relationship' => fn () => $table->string('emergency_contact_relationship', 80)->nullable(),
                    'emergency_contact_number' => fn () => $table->string('emergency_contact_number', 50)->nullable(),
                    'family_history' => fn () => $table->text('family_history')->nullable(),
                    'personal_medical_history' => fn () => $table->text('personal_medical_history')->nullable(),
                    'social_history' => fn () => $table->text('social_history')->nullable(),
                    'laboratory_examinations' => fn () => $table->text('laboratory_examinations')->nullable(),
                    'immunization_record' => fn () => $table->text('immunization_record')->nullable(),
                    'time_in_at' => fn () => $table->timestamp('time_in_at')->nullable(),
                    'time_out_at' => fn () => $table->timestamp('time_out_at')->nullable(),
                ] as $col => $addCol) {
                    if (! Schema::hasColumn('check_ins', $col)) {
                        $addCol();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Forward-only schema reconciliation
    }
};
