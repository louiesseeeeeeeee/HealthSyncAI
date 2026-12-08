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
        if (! Schema::hasTable('medical_supply_dispenses')) {
            Schema::create('medical_supply_dispenses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
                $table->string('patient_number', 50)->nullable();
                $table->string('patient_name', 320)->nullable();
                $table->foreignId('prescription_id')->nullable()->constrained()->restrictOnDelete();
                $table->foreignId('dispensed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('dispensed_by_name', 255)->nullable();
                $table->foreignId('reversal_of_dispense_id')->nullable()
                    ->constrained('medical_supply_dispenses')
                    ->restrictOnDelete()
                    ->unique();
                $table->string('idempotency_key', 100)->unique();
                $table->text('notes')->nullable();
                $table->dateTime('dispensed_at');
                $table->timestamps();

                $table->index(['patient_number', 'dispensed_at']);
                $table->index(['prescription_id', 'dispensed_at']);
            });
        }

        if (! Schema::hasColumn('medical_supply_transactions', 'dispense_id')) {
            Schema::table('medical_supply_transactions', function (Blueprint $table): void {
                $table->foreignId('dispense_id')
                    ->nullable()
                    ->constrained('medical_supply_dispenses')
                    ->restrictOnDelete();
                $table->foreignId('prescription_id')
                    ->nullable()
                    ->constrained()
                    ->restrictOnDelete();
                $table->string('supply_name', 150)->nullable();
                $table->string('unit', 30)->nullable();
                $table->foreignId('reversal_of_transaction_id')
                    ->nullable()
                    ->constrained('medical_supply_transactions')
                    ->restrictOnDelete()
                    ->unique();
                $table->string('idempotency_key', 150)->nullable()->unique();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Supply dispensing and correction audit history must be retained.');
    }
};
