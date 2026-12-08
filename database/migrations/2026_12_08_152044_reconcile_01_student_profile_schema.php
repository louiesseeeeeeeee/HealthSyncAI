<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const REQUIRED_COLUMNS = [
        'id',
        'user_id',
        'school_id',
        'first_name',
        'middle_name',
        'last_name',
        'program',
        'year_level',
        'section',
        'verification_status',
        'verified_by_user_id',
        'verified_at',
        'verification_source',
        'verification_note',
        'is_active',
        'deactivated_at',
        'deactivated_by_user_id',
        'created_at',
        'updated_at',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('student_profiles')) {
            $missingColumns = array_values(array_filter(
                self::REQUIRED_COLUMNS,
                fn (string $column): bool => ! Schema::hasColumn('student_profiles', $column),
            ));

            if ($missingColumns !== []) {
                throw new RuntimeException('The existing student_profiles table is missing required MAIN columns: '.implode(', ', $missingColumns));
            }

            return;
        }

        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('school_id')->unique();
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('program')->nullable();
            $table->string('year_level')->nullable();
            $table->string('section')->nullable();
            $table->string('verification_status')->default('pending');
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_source')->nullable();
            $table->text('verification_note')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('deactivated_at')->nullable();
            $table->foreignId('deactivated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'verification_status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Student profiles and verification history must be preserved; use a forward-only migration.');
    }
};
