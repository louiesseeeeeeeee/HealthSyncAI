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
        $missingColumns = array_values(array_filter(
            ['identity_type', 'identity_number'],
            static fn (string $column): bool => ! Schema::hasColumn('check_ins', $column),
        ));

        if ($missingColumns === []) {
            return;
        }

        Schema::table('check_ins', function (Blueprint $table) use ($missingColumns): void {
            if (in_array('identity_type', $missingColumns, true)) {
                $table->string('identity_type', 20)->nullable();
            }

            if (in_array('identity_number', $missingColumns, true)) {
                $table->string('identity_number', 100)->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Submitted patient identity information must not be removed by rolling back this migration.');
    }
};
