<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->foreignId('physician_user_id')
                ->nullable()
                ->after('provider')
                ->constrained('users')
                ->nullOnDelete();
            $table->index(['physician_user_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        throw new LogicException('Physician appointment assignments are forward-only to preserve clinical audit history.');
    }
};
