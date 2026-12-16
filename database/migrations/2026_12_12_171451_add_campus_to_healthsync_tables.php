<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'patients', 'patient_identities', 'appointments', 'check_ins'] as $tableName) {
            if (Schema::hasTable($tableName) && ! Schema::hasColumn($tableName, 'campus')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('campus', 30)->default('QC')->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['users', 'patients', 'patient_identities', 'appointments', 'check_ins'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'campus')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('campus');
                });
            }
        }
    }
};
