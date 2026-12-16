<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('daily_queue_counters') && ! Schema::hasColumn('daily_queue_counters', 'campus')) {
            Schema::table('daily_queue_counters', function (Blueprint $table) {
                $table->string('campus', 30)->default('qc')->after('clinic_date');
                $table->dropPrimary();
                $table->primary(['clinic_date', 'campus']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('daily_queue_counters') && Schema::hasColumn('daily_queue_counters', 'campus')) {
            Schema::table('daily_queue_counters', function (Blueprint $table) {
                $table->dropPrimary();
                $table->dropColumn('campus');
                $table->primary('clinic_date');
            });
        }
    }
};
