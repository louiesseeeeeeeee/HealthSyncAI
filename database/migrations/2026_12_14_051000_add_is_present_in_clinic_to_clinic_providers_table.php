<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('clinic_providers') && ! Schema::hasColumn('clinic_providers', 'is_present_in_clinic')) {
            Schema::table('clinic_providers', function (Blueprint $table): void {
                $table->boolean('is_present_in_clinic')->default(false)->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clinic_providers') && Schema::hasColumn('clinic_providers', 'is_present_in_clinic')) {
            Schema::table('clinic_providers', function (Blueprint $table): void {
                $table->dropColumn('is_present_in_clinic');
            });
        }
    }
};