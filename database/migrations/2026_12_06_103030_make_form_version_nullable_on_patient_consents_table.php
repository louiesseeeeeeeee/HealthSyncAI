<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('patient_consents', function (Blueprint $table): void {
            $table->string('form_version', 50)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('patient_consents')
            ->whereNull('form_version')
            ->update(['form_version' => 'unversioned']);

        Schema::table('patient_consents', function (Blueprint $table): void {
            $table->string('form_version', 50)->nullable(false)->change();
        });
    }
};
