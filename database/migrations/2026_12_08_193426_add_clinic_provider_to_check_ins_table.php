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
        if (! Schema::hasColumn('check_ins', 'clinic_provider_id')) {
            Schema::table('check_ins', function (Blueprint $table): void {
                $table->foreignId('clinic_provider_id')
                    ->nullable()
                    ->constrained('clinic_providers')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Requested provider assignments must be retained by this forward-only migration.');
    }
};
