<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Student identity is stored in student_profiles; legacy user columns are not restored.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Student identity and verification data must not be removed by rolling back this migration.');
    }
};
