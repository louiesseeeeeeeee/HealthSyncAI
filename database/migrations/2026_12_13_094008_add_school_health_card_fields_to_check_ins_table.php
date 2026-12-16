<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            if (! Schema::hasColumn('check_ins', 'age')) {
                $table->unsignedTinyInteger('age')->nullable()->after('date_of_birth');
            }
            if (! Schema::hasColumn('check_ins', 'civil_status')) {
                $table->string('civil_status', 30)->nullable()->after('gender');
            }
            if (! Schema::hasColumn('check_ins', 'strand_course')) {
                $table->string('strand_course', 120)->nullable()->after('civil_status');
            }

            if (! Schema::hasColumn('check_ins', 'emergency_contact_name')) {
                $table->string('emergency_contact_name', 150)->nullable()->after('address');
            }
            if (! Schema::hasColumn('check_ins', 'emergency_contact_relationship')) {
                $table->string('emergency_contact_relationship', 80)->nullable()->after('emergency_contact_name');
            }
            if (! Schema::hasColumn('check_ins', 'emergency_contact_number')) {
                $table->string('emergency_contact_number', 30)->nullable()->after('emergency_contact_relationship');
            }

            if (! Schema::hasColumn('check_ins', 'family_history')) {
                $table->json('family_history')->nullable()->after('emergency_contact_number');
            }
            if (! Schema::hasColumn('check_ins', 'personal_medical_history')) {
                $table->json('personal_medical_history')->nullable()->after('family_history');
            }
            if (! Schema::hasColumn('check_ins', 'social_history')) {
                $table->json('social_history')->nullable()->after('personal_medical_history');
            }
            if (! Schema::hasColumn('check_ins', 'laboratory_examinations')) {
                $table->json('laboratory_examinations')->nullable()->after('social_history');
            }
            if (! Schema::hasColumn('check_ins', 'immunization_record')) {
                $table->json('immunization_record')->nullable()->after('laboratory_examinations');
            }

            if (! Schema::hasColumn('check_ins', 'time_in_at')) {
                $table->timestamp('time_in_at')->nullable()->after('called_at');
            }
            if (! Schema::hasColumn('check_ins', 'time_out_at')) {
                $table->timestamp('time_out_at')->nullable()->after('time_in_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            $columns = [
                'age',
                'civil_status',
                'strand_course',
                'emergency_contact_name',
                'emergency_contact_relationship',
                'emergency_contact_number',
                'family_history',
                'personal_medical_history',
                'social_history',
                'laboratory_examinations',
                'immunization_record',
                'time_in_at',
                'time_out_at',
            ];

            $existing = array_filter($columns, fn (string $col): bool => Schema::hasColumn('check_ins', $col));

            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }
};
