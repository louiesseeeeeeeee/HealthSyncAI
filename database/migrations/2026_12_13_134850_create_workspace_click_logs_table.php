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
        Schema::create('workspace_click_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role'); // 'admin', 'super-admin', 'staff'
            $table->string('campus')->nullable(); // 'Quezon City', 'Antipolo', etc.
            $table->string('action_type'); // 'sidebar', 'button', 'filter', 'modal'
            $table->string('element_label'); // e.g., 'Approve Appointment', 'Sidebar: Dashboard'
            $table->string('page_url');
            $table->json('metadata')->nullable(); // Optional extra context (e.g., record ID)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('workspace_click_logs');
    }
};
