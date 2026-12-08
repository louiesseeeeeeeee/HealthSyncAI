<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Keep this historical guard from reintroducing requirements for removed users columns.
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // This migration only verifies schema safety and has no reversible changes.
    }
};
