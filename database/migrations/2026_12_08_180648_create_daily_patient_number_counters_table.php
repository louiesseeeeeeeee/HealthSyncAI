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
        Schema::create('daily_patient_number_counters', function (Blueprint $table): void {
            $table->string('branch_code', 2);
            $table->date('registration_date');
            $table->unsignedSmallInteger('last_sequence')->default(0);

            $table->primary(['branch_code', 'registration_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('daily_patient_number_counters');
    }
};
