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
        Schema::table('check_ins', function (Blueprint $table): void {
            $table->json('symptom_concern')->nullable();
            $table->longText('symptom_summary')->nullable();
        });

        Schema::table('patients', function (Blueprint $table): void {
            $table->longText('remarks')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Patient symptom data and remarks are retained by this forward-only migration.');
    }
};
