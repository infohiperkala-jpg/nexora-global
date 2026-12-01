<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseDatabaseBackup;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

class ReleaseDatabaseBackupService
{
    private int $contentBytesWritten = 0;
    public function create(string $planUuid, User $user): ReleaseDatabaseBackup
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! extension_loaded('pdo_mysql')) {
            throw new RuntimeException('A MySQL connection with PDO MySQL is required for a database snapshot.');
        }
        if (! function_exists('gzopen')) {
            throw new RuntimeException('PHP zlib is required for compressed database snapshots.');
        }

        $relativeArchive = null;
        try {
            return DB::transaction(function () use ($planUuid, $user, &$relativeArchive): ReleaseDatabaseBackup {
                $plan = ReleaseUpdatePlan::query()
                    ->where('plan_uuid', $planUuid)
                    ->where('created_by', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($plan->status === 'fully_backed_up') {
                    $existing = $plan->databaseBackup;
                    if (! $existing || $existing->status !== 'verified'
                        || $existing->storage_path !== 'release-database-backups/'.$existing->backup_uuid.'.sql.gz') {
                        throw new RuntimeException('The verified database backup record is missing or unsafe.');
                    }
                    $path = Storage::disk('local')->path($existing->storage_path);
                    $hash = is_file($path) && ! is_link($path) ? hash_file('sha256', $path) : false;
                    if (! is_string($hash) || ! hash_equals($existing->archive_sha256, $hash)) {
                        throw new RuntimeException('The existing private database backup is missing or has changed.');
                    }
                    return $existing;
                }

                if ($plan->status !== 'backed_up') {
                    throw new InvalidArgumentException('A verified file backup is required before creating a database snapshot.');
                }
                if ($plan->expires_at->isPast()) {
                    throw new InvalidArgumentException('The preflight plan has expired. Create a new plan.');
                }

                $fileBackup = $plan->backup;
                if (! $fileBackup || $fileBackup->status !== 'verified'
                    || $fileBackup->storage_path !== 'release-backups/'.$fileBackup->backup_uuid.'.zip') {
                    throw new RuntimeException('A verified private file backup is required.');
                }
                $fileBackupPath = Storage::disk('local')->path($fileBackup->storage_path);
                $fileBackupHash = is_file($fileBackupPath) && ! is_link($fileBackupPath)
                    ? hash_file('sha256', $fileBackupPath) : false;
                if (! is_string($fileBackupHash) || ! hash_equals($fileBackup->archive_sha256, $fileBackupHash)) {
                    throw new RuntimeException('The private file backup is missing or has changed.');
                }

                $pdo = DB::connection()->getPdo();
                $isolation = $this->fetchColumn($pdo, 'SELECT @@transaction_isolation');
                if (! is_string($isolation) || strtoupper(str_replace(' ', '-', $isolation)) !== 'REPEATABLE-READ') {
                    throw new RuntimeException('Database snapshot requires REPEATABLE READ transaction isolation.');
                }

                $originalBuffered = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                try {
                    $databaseName = (string) $this->fetchColumn($pdo, 'SELECT DATABASE()');
                    $serverVersion = (string) $this->fetchColumn($pdo, 'SELECT VERSION()');
                    if ($databaseName === '' || preg_match('/^8\\./', $serverVersion) !== 1) {
                        throw new RuntimeException('A MySQL 8 server and an active database are required for this snapshot.');
                    }

                    $unsupported = [
                        'views' => 'SELECT COUNT(*) FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()',
                        'triggers' => 'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()',
                        'routines' => 'SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()',
                        'events' => 'SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()',
                    ];
                    foreach ($unsupported as $kind => $sql) {
                        if ((int) $this->fetchColumn($pdo, $sql) !== 0) {
                            throw new RuntimeException("Database backup stopped because unsupported schema objects exist ({$kind}).");
                        }
                    }

                    $tableQuery = $pdo->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME");
                    $tables = $tableQuery->fetchAll(PDO::FETCH_ASSOC);
                    $tableQuery->closeCursor();
                    $maxTables = max(1, (int) config('release.database_backup.max_tables', 1000));
                    if (! is_array($tables) || count($tables) < 1 || count($tables) > $maxTables) {
                        throw new RuntimeException('The database table count is empty or exceeds the configured backup limit.');
                    }
                    foreach ($tables as $table) {
                        if (strtoupper((string) ($table['ENGINE'] ?? '')) !== 'INNODB') {
                            throw new RuntimeException("Database backup requires InnoDB tables; unsupported engine found on [{$table['TABLE_NAME']}].");
                        }
                    }

                    $backupUuid = (string) Str::uuid();
                    $relativeArchive = 'release-database-backups/'.$backupUuid.'.sql.gz';
                    $disk = Storage::disk('local');
                    $disk->makeDirectory('release-database-backups');
                    $absoluteArchive = $disk->path($relativeArchive);
                    $parent = dirname($absoluteArchive);
                    $privateRoot = realpath($disk->path(''));
                    $resolvedParent = realpath($parent);
                    if ($privateRoot === false || $resolvedParent === false || is_link($parent)
                        || ! str_starts_with($resolvedParent.DIRECTORY_SEPARATOR, rtrim($privateRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                        throw new RuntimeException('The private database backup directory is missing or unsafe.');
                    }
                    $availableBytes = disk_free_space($parent);
                    if ((is_float($availableBytes) || is_int($availableBytes)) && $availableBytes < 16 * 1024 * 1024) {
                        throw new RuntimeException('Insufficient reported free disk space for a database snapshot.');
                    }

                    $level = min(9, max(1, (int) config('release.database_backup.gzip_level', 6)));
                    $stream = gzopen($absoluteArchive, 'wb'.$level);
                    if ($stream === false) {
                        throw new RuntimeException('Unable to create the private compressed database snapshot.');
                    }

                    $this->contentBytesWritten = 0;
                    $tableManifest = [];
                    $totalBytes = 0;
                    $totalRows = 0;
                    try {
                        $this->writeGzip($stream, "-- NEXORA GLOBAL MySQL logical snapshot\n-- Restore only into a new, empty database after review.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n\n");
                        foreach ($tables as $table) {
                            $tableName = (string) $table['TABLE_NAME'];
                            $quotedTable = $this->quoteIdentifier($tableName);
                            $createQuery = $pdo->query("SHOW CREATE TABLE {$quotedTable}");
                            $create = $createQuery->fetch(PDO::FETCH_ASSOC);
                            $createQuery->closeCursor();
                            $createSql = $create['Create Table'] ?? null;
                            if (! is_string($createSql) || $createSql === '') {
                                throw new RuntimeException("Unable to read database table schema [{$tableName}].");
                            }
                            $this->writeGzip($stream, $createSql.";\n\n");

                            $columnQuery = $pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
                            $columnQuery->execute([$tableName]);
                            $columnRows = $columnQuery->fetchAll(PDO::FETCH_ASSOC);
                            $columnQuery->closeCursor();
                            $columns = [];
                            $types = [];
                            foreach ($columnRows as $column) {
                                $name = (string) $column['COLUMN_NAME'];
                                $extra = strtolower((string) ($column['EXTRA'] ?? ''));
                                if (preg_match('/(?:virtual|stored)\\s+generated/', $extra) === 1 || str_contains($extra, 'invisible')) {
                                    throw new RuntimeException("Database backup does not support generated or invisible columns [{$tableName}.{$name}].");
                                }
                                $columns[] = $name;
                                $types[$name] = strtolower((string) $column['DATA_TYPE']);
                            }
                            if ($columns === []) {
                                throw new RuntimeException("Database table has no readable columns [{$tableName}].");
                            }

                            $select = $pdo->query("SELECT * FROM {$quotedTable}");
                            $columnSql = implode(', ', array_map(fn (string $name): string => $this->quoteIdentifier($name), $columns));
                            $prefix = "INSERT INTO {$quotedTable} ({$columnSql}) VALUES ";
                            $batch = [];
                            $batchBytes = 0;
                            $tableRows = 0;

                            while (($row = $select->fetch(PDO::FETCH_ASSOC)) !== false) {
                                $values = [];
                                foreach ($columns as $column) {
                                    $value = $row[$column];
                                    if (is_resource($value)) {
                                        $value = stream_get_contents($value);
                                    }
                                    if ($value === false) {
                                        throw new RuntimeException("Unable to read a binary database value in [{$tableName}].");
                                    }
                                    if ($value === null) {
                                        $values[] = 'NULL';
                                    } elseif (in_array($types[$column], ['binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bit', 'geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring', 'multipolygon', 'geometrycollection'], true)) {
                                        $values[] = '0x'.bin2hex((string) $value);
                                    } else {
                                        $quoted = $pdo->quote((string) $value, PDO::PARAM_STR);
                                        if (! is_string($quoted)) {
                                            throw new RuntimeException("Unable to quote a database value in [{$tableName}].");
                                        }
                                        $values[] = $quoted;
                                    }
                                    $totalBytes += is_string($value) ? strlen($value) : 0;
                                    if ($totalBytes > max(1, (int) config('release.database_backup.max_total_bytes', 2147483648))) {
                                        throw new RuntimeException('The database snapshot exceeds the configured data-size limit.');
                                    }
                                }

                                $tuple = '('.implode(', ', $values).')';
                                $batch[] = $tuple;
                                $batchBytes += strlen($tuple);
                                $tableRows++;
                                $totalRows++;
                                if ($totalRows > max(1, (int) config('release.database_backup.max_rows', 10000000))) {
                                    throw new RuntimeException('The database row count exceeds the configured backup limit.');
                                }
                                if (count($batch) >= 100 || $batchBytes >= 512 * 1024) {
                                    $this->writeGzip($stream, $prefix.implode(",\n", $batch).";\n");
                                    $batch = [];
                                    $batchBytes = 0;
                                }
                            }
                            $select->closeCursor();
                            if ($batch !== []) {
                                $this->writeGzip($stream, $prefix.implode(",\n", $batch).";\n");
                            }
                            $this->writeGzip($stream, "\n");
                            $tableManifest[] = ['name' => $tableName, 'engine' => 'InnoDB', 'rows' => $tableRows];
                        }
                        $this->writeGzip($stream, "SET UNIQUE_CHECKS=1;\nSET FOREIGN_KEY_CHECKS=1;\n");
                    } finally {
                        gzclose($stream);
                    }

                    @chmod($absoluteArchive, 0600);
                    [$contentHash, $contentBytes] = $this->verifyGzip($absoluteArchive);
                    $archiveHash = hash_file('sha256', $absoluteArchive);
                    $archiveBytes = filesize($absoluteArchive);
                    if (! is_string($archiveHash) || ! is_int($archiveBytes) || $archiveBytes < 1
                        || $archiveBytes > max(1, (int) config('release.database_backup.max_total_bytes', 2147483648))) {
                        throw new RuntimeException('Unable to verify the compressed database snapshot.');
                    }

                    $manifest = [
                        'schema_version' => 1,
                        'product' => 'NEXORA GLOBAL MYSQL BACKUP',
                        'backup_id' => $backupUuid,
                        'plan_id' => $plan->plan_uuid,
                        'release_id' => $plan->release_id,
                        'release_version' => $plan->release_version,
                        'database_name' => $databaseName,
                        'server_version' => $serverVersion,
                        'created_at' => now()->toIso8601String(),
                        'tables' => $tableManifest,
                        'table_count' => count($tableManifest),
                        'row_count' => $totalRows,
                        'content_bytes' => $contentBytes,
                        'content_sha256' => $contentHash,
                        'archive_bytes' => $archiveBytes,
                        'archive_sha256' => $archiveHash,
                        'file_backup_sha256' => $fileBackupHash,
                    ];

                    $backup = ReleaseDatabaseBackup::query()->create([
                        'backup_uuid' => $backupUuid,
                        'release_update_plan_id' => $plan->id,
                        'created_by' => $user->id,
                        'status' => 'verified',
                        'storage_path' => $relativeArchive,
                        'archive_sha256' => $archiveHash,
                        'content_sha256' => $contentHash,
                        'archive_bytes' => $archiveBytes,
                        'content_bytes' => $contentBytes,
                        'table_count' => count($tableManifest),
                        'row_count' => $totalRows,
                        'manifest' => $manifest,
                        'verified_at' => now(),
                    ]);
                    $plan->update(['status' => 'fully_backed_up']);
                    return $backup;
                } finally {
                    $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $originalBuffered);
                }
            }, 1);
        } catch (Throwable $exception) {
            if ($relativeArchive !== null) {
                Storage::disk('local')->delete($relativeArchive);
            }
            throw $exception;
        }
    }


    private function fetchColumn(PDO $pdo, string $sql): mixed
    {
        $statement = $pdo->query($sql);
        try {
            return $statement->fetchColumn();
        } finally {
            $statement->closeCursor();
        }
    }


    private function writeGzip($stream, string $contents): void
    {
        $this->contentBytesWritten += strlen($contents);
        if ($this->contentBytesWritten > max(1, (int) config('release.database_backup.max_total_bytes', 2147483648))) {
            throw new RuntimeException('The generated SQL snapshot exceeds the configured content-size limit.');
        }
        $written = gzwrite($stream, $contents);
        if (! is_int($written) || $written !== strlen($contents)) {
            throw new RuntimeException('Unable to write the compressed private database snapshot.');
        }
    }

    private function verifyGzip(string $path): array
    {
        if (is_link($path) || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The compressed database snapshot is missing or unsafe.');
        }
        $stream = gzopen($path, 'rb');
        if ($stream === false) {
            throw new RuntimeException('The compressed database snapshot cannot be reopened.');
        }
        $context = hash_init('sha256');
        $bytes = 0;
        try {
            while (! gzeof($stream)) {
                $chunk = gzread($stream, 1024 * 1024);
                if ($chunk === false) {
                    throw new RuntimeException('The compressed database snapshot failed decompression verification.');
                }
                if ($chunk === '') {
                    continue;
                }
                $bytes += strlen($chunk);
                hash_update($context, $chunk);
            }
        } finally {
            gzclose($stream);
        }
        return [hash_final($context), $bytes];
    }

    private function quoteIdentifier(string $identifier): string
    {
        $tick = chr(96);
        return $tick.str_replace($tick, $tick.$tick, $identifier).$tick;
    }
}
