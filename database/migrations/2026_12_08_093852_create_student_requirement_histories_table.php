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
        Schema::create('student_requirement_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_requirement_id')->constrained()->restrictOnDelete();
            $table->foreignId('patient_identity_id')->constrained()->restrictOnDelete();
            $table->string('requirement_name', 150);
            $table->string('status', 30);
            $table->text('assessment')->nullable();
            $table->text('intervention')->nullable();
            $table->date('follow_up_at')->nullable();
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_identity_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_requirement_histories');
    }
};
