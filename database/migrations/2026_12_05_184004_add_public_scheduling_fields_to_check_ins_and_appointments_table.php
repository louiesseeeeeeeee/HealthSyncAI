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
            $table->string('visit_type', 32)->default('walk_in');
            $table->dateTime('requested_at')->nullable();
            $table->index(['requested_at', 'status']);
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('check_in_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->index(['scheduled_at', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropIndex(['scheduled_at', 'status']);
            $table->dropUnique(['check_in_id']);
            $table->dropConstrainedForeignId('check_in_id');
        });

        Schema::table('check_ins', function (Blueprint $table) {
            $table->dropIndex(['requested_at', 'status']);
            $table->dropColumn(['visit_type', 'requested_at']);
        });
    }
};
