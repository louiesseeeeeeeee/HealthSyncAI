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
        if (! Schema::hasColumn('patient_identities', 'section')) {
            Schema::table('patient_identities', function (Blueprint $table): void {
                $table->string('section', 100)->nullable()->after('year_level');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Student identity sections must be retained by this forward-only migration.');
    }
};
