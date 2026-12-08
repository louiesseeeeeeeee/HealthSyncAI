<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PDOException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use UnexpectedValueException;

class SystemMonitoringService
{
    private const MAX_SCANNED_FILES = 10000;

    /**
     * @return array{
     *   database: array{status: string, driver: string, size_bytes: int|null},
     *   storage: array{status: string, used_bytes: int|null, total_bytes: int|null, free_bytes: int|null, used_percent: float|null, warning: string|null},
     *   backups: array{status: string, message: string},
     *   infrastructure: array{status: string, message: string}
     * }
     */
    public function snapshot(): array
    {
        return [
            'database' => $this->databaseMetrics(),
            'storage' => $this->storageMetrics(),
            'backups' => [
                'status' => 'unavailable',
                'message' => 'Backup inventory and restoration checks are not configured.',
            ],
            'infrastructure' => [
                'status' => 'unavailable',
                'message' => 'Provider-level availability and infrastructure metrics are not connected.',
            ],
        ];
    }

    /**
     * @return array{status: string, driver: string, size_bytes: int|null}
     */
    private function databaseMetrics(): array
    {
        $driver = null;

        try {
            $connection = DB::connection();
            $driver = $connection->getDriverName();
            $connection->select('SELECT 1');
        } catch (PDOException|QueryException) {
            return [
                'status' => 'unavailable',
                'driver' => $driver ?? (string) config('database.default'),
                'size_bytes' => null,
            ];
        }

        return [
            'status' => 'healthy',
            'driver' => $driver,
            'size_bytes' => $this->databaseSize($driver),
        ];
    }

    private function databaseSize(string $driver): ?int
    {
        try {
            $size = match ($driver) {
                'sqlite' => $this->sqliteSize(),
                'mysql' => DB::selectOne(
                    'SELECT COALESCE(SUM(data_length + index_length), 0) AS size_bytes FROM information_schema.tables WHERE table_schema = DATABASE()',
                )?->size_bytes,
                'pgsql' => DB::selectOne(
                    'SELECT pg_database_size(current_database()) AS size_bytes',
                )?->size_bytes,
                'sqlsrv' => DB::selectOne(
                    'SELECT COALESCE(SUM(size), 0) * 8192 AS size_bytes FROM sys.database_files',
                )?->size_bytes,
                default => null,
            };
        } catch (PDOException|QueryException) {
            return null;
        }

        return is_numeric($size) ? (int) $size : null;
    }

    private function sqliteSize(): ?int
    {
        $path = config('database.connections.'.config('database.default').'.database');

        if (! is_string($path) || $path === ':memory:' || ! is_file($path) || ! is_readable($path)) {
            return null;
        }

        $size = filesize($path);

        return $size === false ? null : $size;
    }

    /**
     * @return array{status: string, used_bytes: int|null, total_bytes: int|null, free_bytes: int|null, used_percent: float|null, warning: string|null}
     */
    private function storageMetrics(): array
    {
        $path = storage_path('app');
        $totalBytes = disk_total_space($path);
        $freeBytes = disk_free_space($path);
        $usedBytes = $this->directoryUsage($path);

        if ($totalBytes === false || $freeBytes === false || $usedBytes === null || $totalBytes <= 0) {
            return [
                'status' => 'unavailable',
                'used_bytes' => null,
                'total_bytes' => null,
                'free_bytes' => null,
                'used_percent' => null,
                'warning' => 'Storage usage or filesystem capacity could not be measured safely.',
            ];
        }

        $usedPercent = round((($totalBytes - $freeBytes) / $totalBytes) * 100, 1);

        return [
            'status' => $usedPercent >= 95 ? 'critical' : ($usedPercent >= 85 ? 'warning' : 'healthy'),
            'used_bytes' => $usedBytes,
            'total_bytes' => (int) $totalBytes,
            'free_bytes' => (int) $freeBytes,
            'used_percent' => $usedPercent,
            'warning' => $usedPercent >= 85 ? 'The storage filesystem is nearing capacity.' : null,
        ];
    }

    private function directoryUsage(string $path): ?int
    {
        if (! is_dir($path) || ! is_readable($path)) {
            return null;
        }

        $bytes = 0;
        $scannedFiles = 0;

        try {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            );

            foreach ($files as $file) {
                if (! $file instanceof SplFileInfo || $file->isLink() || ! $file->isFile()) {
                    continue;
                }

                $scannedFiles++;
                if ($scannedFiles > self::MAX_SCANNED_FILES || ! $file->isReadable()) {
                    return null;
                }

                $bytes += $file->getSize();
            }
        } catch (UnexpectedValueException) {
            return null;
        }

        return $bytes;
    }
}
