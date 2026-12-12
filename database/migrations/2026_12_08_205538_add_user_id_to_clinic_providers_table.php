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
        if (Schema::hasColumn('clinic_providers', 'user_id')) {
            return;
        }

        Schema::table('clinic_providers', function (Blueprint $table): void {
            $table->foreignId('user_id')
                ->nullable()
                ->unique()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('clinic_providers', 'user_id')) {
            return;
        }

        if (DB::table('clinic_providers')->whereNotNull('user_id')->exists()) {
            throw new LogicException('Provider account links must be preserved; use a forward-only migration.');
        }

        Schema::table('clinic_providers', function (Blueprint $table): void {
            $table->dropUnique(['user_id']);
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
