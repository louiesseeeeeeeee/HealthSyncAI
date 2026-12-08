<?php

use App\Services\AppointmentAvailability;
use App\Services\DailyQueueNumberAllocator;
use App\Support\ClinicTime;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

it('allows only one SQLite reservation for the final appointment slot', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('Process control is required to exercise SQLite concurrency.');
    }

    $databasePath = tempnam(sys_get_temp_dir(), 'healthsync-slot-');
    $startPath = $databasePath.'.start';
    $resultPaths = [$databasePath.'.first', $databasePath.'.second'];
    $originalDatabase = config('database.connections.sqlite.database');
    $children = [];
    $waitedChildren = [];

    config(['database.connections.sqlite.database' => $databasePath]);
    DB::purge('sqlite');

    try {
        Schema::create('appointments', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('scheduled_at');
            $table->string('status');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('role');
            $table->string('approval_status');
            $table->boolean('is_active');
        });
        Schema::create('clinic_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active');
            $table->string('duty_status')->default('unavailable');
        });
        Schema::create('provider_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('clinic_provider_id');
            $table->date('scheduled_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('availability_status');
        });
        DB::table('clinic_providers')->insert([
            'name' => 'Synthetic scheduled provider',
            'is_active' => true,
            'duty_status' => 'on_duty',
        ]);
        DB::table('provider_schedules')->insert([
            'clinic_provider_id' => 1,
            'scheduled_date' => '2026-12-07',
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'availability_status' => 'available',
        ]);

        it('allocates distinct daily queue numbers to simultaneous SQLite registrations', function () {
            if (! function_exists('pcntl_fork')) {
                $this->markTestSkipped('Process control is required to exercise SQLite concurrency.');
            }

            $databasePath = tempnam(sys_get_temp_dir(), 'healthsync-queue-');
            $startPath = $databasePath.'.start';
            $resultPaths = [$databasePath.'.first', $databasePath.'.second'];
            $originalDatabase = config('database.connections.sqlite.database');
            $children = [];
            $waitedChildren = [];

            config(['database.connections.sqlite.database' => $databasePath]);
            DB::purge('sqlite');

            try {
                Schema::create('check_ins', function (Blueprint $table): void {
                    $table->id();
                    $table->date('check_in_date')->nullable();
                    $table->unsignedInteger('queue_number')->nullable();
                });
                Schema::create('daily_queue_counters', function (Blueprint $table): void {
                    $table->date('clinic_date')->primary();
                    $table->unsignedInteger('last_number')->default(0);
                });
                DB::purge('sqlite');

                foreach ($resultPaths as $resultPath) {
                    $pid = pcntl_fork();

                    if ($pid === -1) {
                        throw new RuntimeException('Unable to start a SQLite queue worker.');
                    }

                    if ($pid === 0) {
                        try {
                            DB::purge('sqlite');

                            while (! file_exists($startPath)) {
                                usleep(1_000);
                            }

                            $number = app(DailyQueueNumberAllocator::class)->nextNumber('2026-12-07');
                            file_put_contents($resultPath, (string) $number);
                            exit(0);
                        } catch (Throwable $exception) {
                            file_put_contents($resultPath, 'error:'.$exception::class);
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

                $numbers = array_map(
                    fn (string $path): int => (int) file_get_contents($path),
                    $resultPaths,
                );
                sort($numbers);

                expect($numbers)->toBe([1, 2]);
                expect(DB::table('daily_queue_counters')->where('clinic_date', '2026-12-07')->value('last_number'))->toBe(2);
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

        Schema::create('check_ins', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('requested_at')->nullable();
            $table->string('visit_type')->nullable();
            $table->string('status');
        });

        Schema::create('appointment_slot_locks', function (Blueprint $table): void {
            $table->string('slot_at', 19)->primary();
        });

        DB::table('appointments')->insert([
            ['scheduled_at' => '2026-12-07 09:00:00', 'status' => 'scheduled'],
            ['scheduled_at' => '2026-12-07 09:00:00', 'status' => 'scheduled'],
            ['scheduled_at' => '2026-12-07 09:30:00', 'status' => 'scheduled'],
        ]);

        DB::purge('sqlite');
        $this->travelTo(new DateTimeImmutable('2026-12-07T00:00:00+00:00'));

        foreach ($resultPaths as $index => $resultPath) {
            $requestedAt = $index === 0 ? '2026-12-07 09:00:00' : '2026-12-07 09:30:00';
            $pid = pcntl_fork();

            if ($pid === -1) {
                throw new RuntimeException('Unable to start a SQLite concurrency worker.');
            }

            if ($pid === 0) {
                try {
                    DB::purge('sqlite');

                    while (! file_exists($startPath)) {
                        usleep(1_000);
                    }

                    $reservation = app(AppointmentAvailability::class)->reserveIfAvailable(
                        ClinicTime::parseAppointment($requestedAt),
                        function () use ($requestedAt): bool {
                            usleep(250_000);

                            return DB::table('appointments')->insert([
                                'scheduled_at' => $requestedAt,
                                'status' => 'scheduled',
                            ]);
                        },
                    );

                    file_put_contents($resultPath, $reservation === null ? 'full' : 'reserved');
                    exit(0);
                } catch (Throwable $exception) {
                    file_put_contents($resultPath, 'error:'.$exception::class);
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

        $outcomes = array_map(fn (string $path): string => file_get_contents($path), $resultPaths);

        expect($outcomes)->toContain('reserved')->toContain('full');
        expect(DB::table('appointments')
            ->where('scheduled_at', '>=', '2026-12-07 09:00:00')
            ->where('scheduled_at', '<', '2026-12-07 10:00:00')
            ->count())->toBe(4);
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
