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
        Schema::table('patient_vaccinations', function (Blueprint $table) {
            $table->string('vaccine_category', 30)->nullable();
            $table->string('covid_brand', 100)->nullable();
            $table->string('other_vaccine_type', 100)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Vaccination classification data is retained by this forward-only migration.');
    }
};
