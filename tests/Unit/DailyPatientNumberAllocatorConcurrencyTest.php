<?php

use App\Services\DailyPatientNumberAllocator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

it('allocates distinct patient numbers to simultaneous SQLite registrations', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Process control is required to exercise SQLite concurrency.');
    }

    $databasePath = tempnam(sys_get_temp_dir(), 'healthsync-patient-number-');
    $startPath = $databasePath.'.start';
    $resultPaths = [$databasePath.'.first', $databasePath.'.second'];
    $originalDatabase = config('database.connections.sqlite.database');
    $children = [];
    $waitedChildren = [];

    config(['database.connections.sqlite.database' => $databasePath]);
    DB::purge('sqlite');

    try {
        Schema::create('patients', function (Blueprint $table): void {
            $table->id();
            $table->string('patient_number')->unique();
            $table->softDeletes();
        });
        Schema::create('daily_patient_number_counters', function (Blueprint $table): void {
            $table->string('branch_code', 2);
            $table->date('registration_date');
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->primary(['branch_code', 'registration_date']);
        });
        DB::table('patients')->insert([
            'patient_number' => 'PATQC-20261210-999',
        ]);

        $this->travelTo(new DateTimeImmutable('2026-12-10T01:00:00+00:00'));

        foreach ($resultPaths as $resultPath) {
            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Unable to start a patient number worker.');
            }

            if ($pid === 0) {
                try {
                    DB::purge('sqlite');

                    while (! file_exists($startPath)) {
                        usleep(1_000);
                    }

                    $number = app(DailyPatientNumberAllocator::class)->nextNumber();
                    file_put_contents($resultPath, $number);
                    exit(0);
                } catch (Throwable $exception) {
                    file_put_contents($resultPath, 'error:'.$exception::class.':'.$exception->getMessage());
                    exit(1);
                }
            }

            $children[] = $pid;
        }

        touch($startPath);

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $waitedChildren[] = $pid;
            expect(pcntl_wifexited($status))->toBeTrue();
            expect(pcntl_wexitstatus($status))->toBe(0);
        }

        $numbers = array_map(fn (string $path): string => file_get_contents($path), $resultPaths);
        sort($numbers);

        expect($numbers)->toBe(['PATQC-20261210-1000', 'PATQC-20261210-1001'])
            ->and(DB::table('daily_patient_number_counters')
                ->where('branch_code', 'QC')
                ->where('registration_date', '2026-12-10')
                ->value('last_sequence'))->toBe(1001);
    } finally {
        touch($startPath);

        foreach ($children as $pid) {
            if (! in_array($pid, $waitedChildren, true)) {
                pcntl_waitpid($pid, $status);
            }
        }

        DB::purge('sqlite');
        config(['database.connections.sqlite.database' => $originalDatabase]);
        DB::purge('sqlite');

        foreach ([$databasePath, $startPath, ...$resultPaths] as $path) {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }
});
