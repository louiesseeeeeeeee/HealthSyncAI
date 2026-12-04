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
        Schema::table('check_ins', function (Blueprint $table) {
            $table->timestamp('queue_registered_at')->nullable();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedSmallInteger('appointments_due_at_registration')->default(0);
            $table->unsignedSmallInteger('consultations_in_progress_at_registration')->default(0);

            $table->index(['status', 'check_in_date', 'queue_registered_at']);
            $table->index(['called_at', 'check_in_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropIndex(['status', 'check_in_date', 'queue_registered_at']);
            $table->dropIndex(['called_at', 'check_in_date']);
            $table->dropColumn([
                'queue_registered_at',
                'called_at',
                'completed_at',
                'appointments_due_at_registration',
                'consultations_in_progress_at_registration',
            ]);
        });
    }
};
