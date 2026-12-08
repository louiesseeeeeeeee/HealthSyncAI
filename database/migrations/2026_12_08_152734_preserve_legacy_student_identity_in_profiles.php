<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')
            || ! Schema::hasTable('student_profiles')
            || ! Schema::hasColumns('users', ['role', 'school_id', 'first_name', 'last_name'])
            || ! Schema::hasColumn('student_profiles', 'school_id')) {
            return;
        }

        DB::table('users')
            ->where('role', 'student')
            ->whereNotNull('school_id')
            ->orderBy('id')
            ->chunkById(100, function ($students): void {
                foreach ($students as $student) {
                    if (blank($student->school_id)
                        || DB::table('student_profiles')->where('user_id', $student->id)->exists()
                        || DB::table('student_profiles')->where('school_id', $student->school_id)->exists()
                        || blank($student->first_name)
                        || blank($student->last_name)) {
                        continue;
                    }

                    $attributes = [
                        'user_id' => $student->id,
                        'school_id' => $student->school_id,
                        'first_name' => $student->first_name,
                        'last_name' => $student->last_name,
                        'verification_status' => isset($student->school_id_verified_at) ? 'verified' : 'pending',
                        'verified_at' => $student->school_id_verified_at ?? null,
                        'verified_by_user_id' => $student->school_id_verified_by_user_id ?? null,
                    ];

                    foreach (['middle_name', 'year_level', 'created_at', 'updated_at'] as $column) {
                        if (Schema::hasColumn('users', $column)
                            && Schema::hasColumn('student_profiles', $column)
                            && isset($student->{$column})) {
                            $attributes[$column] = $student->{$column};
                        }
                    }

                    DB::table('student_profiles')->insert($attributes);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Student identity data copied to profiles must not be deleted by rolling back this migration.');
    }
};
