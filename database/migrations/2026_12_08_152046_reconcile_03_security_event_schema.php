<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('security_events')) {
            throw new RuntimeException('The security_events table was not created by its preceding migration.');
        }

        $requiredColumns = [
            'id',
            'event_type',
            'actor_user_id',
            'target_user_id',
            'ip_fingerprint',
            'identifier_fingerprint',
            'metadata',
            'created_at',
            'updated_at',
        ];
        $missingRequiredColumns = array_values(array_filter(
            $requiredColumns,
            fn (string $column): bool => ! Schema::hasColumn('security_events', $column),
        ));

        if ($missingRequiredColumns !== []) {
            throw new RuntimeException('The existing security_events table is missing required MAIN columns: '.implode(', ', $missingRequiredColumns));
        }

        $missingSubjectFingerprint = ! Schema::hasColumn('security_events', 'subject_fingerprint');
        $missingOccurredAt = ! Schema::hasColumn('security_events', 'occurred_at');

        if ($missingSubjectFingerprint || $missingOccurredAt) {
            Schema::table('security_events', function (Blueprint $table) use ($missingSubjectFingerprint, $missingOccurredAt): void {
                if ($missingSubjectFingerprint) {
                    $table->char('subject_fingerprint', 64)->nullable();
                }

                if ($missingOccurredAt) {
                    $table->timestamp('occurred_at')->nullable();
                }
            });
        }

        if ($missingOccurredAt && Schema::hasColumn('security_events', 'created_at')) {
            DB::table('security_events')
                ->whereNull('occurred_at')
                ->update(['occurred_at' => DB::raw('created_at')]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Security event history is append-only and cannot be reversed.');
    }
};
