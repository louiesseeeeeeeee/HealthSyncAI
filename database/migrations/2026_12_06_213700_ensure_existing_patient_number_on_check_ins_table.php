<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('check_ins', 'existing_patient_number')) {
            Schema::table('check_ins', function (Blueprint $table): void {
                $table->string('existing_patient_number', 30)->nullable();
            });
        }
    }

    public function down(): void
    {
        // The column is owned by an earlier migration and must remain for the check-in flow.
    }
};
