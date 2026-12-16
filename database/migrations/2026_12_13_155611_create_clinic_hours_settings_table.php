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
        Schema::create('clinic_hours_settings', function (Blueprint $table) {
            $table->id();
            $table->string('campus')->unique(); // 'qc', 'antipolo'
            $table->boolean('weekday_open')->default(true);
            $table->string('weekday_start', 5)->default('08:00');
            $table->string('weekday_end', 5)->default('17:00');
            $table->boolean('weekend_open')->default(false);
            $table->string('weekend_start', 5)->default('08:00');
            $table->string('weekend_end', 5)->default('12:00');
            $table->string('lunch_start', 5)->nullable()->default('12:00');
            $table->string('lunch_end', 5)->nullable()->default('13:00');
            $table->timestamps();
        });
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('clinic_hours_settings');
    }
};
