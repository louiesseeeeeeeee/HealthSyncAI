<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Keep this historical migration as a ledger marker without destroying student data.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Student identity data must not be changed by rolling back this historical migration.');
    }
};
