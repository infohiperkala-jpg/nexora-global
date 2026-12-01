<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseBackupPairVerification;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class ReleaseBackupPairVerificationService
{
    public function verify(string $planUuid, User $user): ReleaseBackupPairVerification
    {
        $plan = ReleaseUpdatePlan::query()
            ->where('plan_uuid', $planUuid)
            ->where('created_by', $user->id)
            ->firstOrFail();

        if ($plan->status !== 'fully_backed_up' || $plan->expires_at->isPast() || $plan->stale_at !== null) {
            throw new RuntimeException('Only a current, fully backed-up release plan can be verified.');
        }

        $file = $plan->backup;
        $database = $plan->databaseBackup;
        if (! $file || ! $database || $file->status !== 'verified' || $database->status !== 'verified'
            || $file->created_by !== $user->id || $database->created_by !== $user->id
            || $file->release_update_plan_id !== $plan->id || $database->release_update_plan_id !== $plan->id
            || $file->storage_path !== 'release-backups/'.$file->backup_uuid.'.zip'
            || $database->storage_path !== 'release-database-backups/'.$database->backup_uuid.'.sql.gz') {
            throw new RuntimeException('A matching pair of verified private backups owned by this administrator is required.');
        }

        $filePath = $this->privateFile($file->storage_path, $file->archive_sha256, (int) $file->archive_bytes);
        $databasePath = $this->privateFile($database->storage_path, $database->archive_sha256, (int) $database->archive_bytes);
        $this->verifyZip($filePath, $file->manifest, $file->backup_uuid, $plan->plan_uuid, $plan->release_id, $plan->release_version);
        [$contentHash, $contentBytes] = $this->verifyGzip($databasePath);

        $manifest = $database->manifest;
        if (! is_array($manifest)
            || ($manifest['schema_version'] ?? null) !== 1
            || ($manifest['product'] ?? null) !== 'NEXORA GLOBAL MYSQL BACKUP'
            || ! $this->validDatabaseTableInventory($manifest)
            || ($manifest['backup_id'] ?? null) !== $database->backup_uuid
            || ($manifest['plan_id'] ?? null) !== $plan->plan_uuid
            || ($manifest['release_id'] ?? null) !== $plan->release_id
            || ($manifest['release_version'] ?? null) !== $plan->release_version
            || ($manifest['file_backup_sha256'] ?? null) !== $file->archive_sha256
            || ($manifest['archive_sha256'] ?? null) !== $database->archive_sha256
            || ($manifest['content_sha256'] ?? null) !== $database->content_sha256
            || (int) ($manifest['archive_bytes'] ?? -1) !== (int) $database->archive_bytes
            || (int) ($manifest['content_bytes'] ?? -1) !== (int) $database->content_bytes
            || (int) ($manifest['table_count'] ?? -1) !== (int) $database->table_count
            || (int) ($manifest['row_count'] ?? -1) !== (int) $database->row_count
            || ! hash_equals($database->content_sha256, $contentHash)
            || $database->content_bytes !== $contentBytes
            || ! is_array($file->manifest['files'] ?? null)
            || count($file->manifest['files']) !== (int) $file->file_count) {
            throw new RuntimeException('The database backup manifest or decompressed SQL digest does not match its verified record and file backup.');
        }

        // Re-read both archives immediately before the final metadata lock.
        $filePath = $this->privateFile($file->storage_path, $file->archive_sha256, (int) $file->archive_bytes);
        $databasePath = $this->privateFile($database->storage_path, $database->archive_sha256, (int) $database->archive_bytes);

        return DB::transaction(function () use ($planUuid, $user, $file, $database, $plan, $filePath, $databasePath): ReleaseBackupPairVerification {
            $locked = ReleaseUpdatePlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
            $lockedFile = $locked->backup()->lockForUpdate()->first();
            $lockedDatabase = $locked->databaseBackup()->lockForUpdate()->first();
            if ($locked->status !== 'fully_backed_up' || $locked->expires_at->isPast() || $locked->stale_at !== null
                || ! $lockedFile || ! $lockedDatabase
                || $lockedFile->id !== $file->id || $lockedDatabase->id !== $database->id
                || $lockedFile->release_update_plan_id !== $locked->id
                || $lockedDatabase->release_update_plan_id !== $locked->id
                || $lockedFile->created_by !== $user->id || $lockedDatabase->created_by !== $user->id
                || $lockedFile->status !== 'verified' || $lockedDatabase->status !== 'verified'
                || $lockedFile->backup_uuid !== $file->backup_uuid
                || $lockedDatabase->backup_uuid !== $database->backup_uuid
                || $lockedFile->storage_path !== $file->storage_path
                || $lockedDatabase->storage_path !== $database->storage_path
                || $lockedFile->archive_sha256 !== $file->archive_sha256
                || $lockedFile->archive_bytes !== $file->archive_bytes
                || $lockedFile->file_count !== $file->file_count
                || $lockedDatabase->archive_sha256 !== $database->archive_sha256
                || $lockedDatabase->archive_bytes !== $database->archive_bytes
                || $lockedDatabase->content_sha256 !== $database->content_sha256
                || $lockedDatabase->content_bytes !== $database->content_bytes
                || $lockedDatabase->table_count !== $database->table_count
                || $lockedDatabase->row_count !== $database->row_count
                || $lockedFile->manifest !== $file->manifest || $lockedDatabase->manifest !== $database->manifest
                || $locked->release_id !== $plan->release_id || $locked->release_version !== $plan->release_version
                || $locked->plan_uuid !== $planUuid || $locked->created_by !== $user->id
                || $this->currentHash($filePath) !== $file->archive_sha256
                || $this->currentHash($databasePath) !== $database->archive_sha256) {
                throw new RuntimeException('Backup metadata or files changed during pair verification. Start again with a fresh plan if needed.');
            }

            $payload = [
                'schema_version' => 1,
                'plan_id' => $plan->plan_uuid,
                'release_id' => $plan->release_id,
                'release_version' => $plan->release_version,
                'file_backup_id' => $file->backup_uuid,
                'file_archive_sha256' => $file->archive_sha256,
                'file_archive_bytes' => (int) $file->archive_bytes,
                'database_backup_id' => $database->backup_uuid,
                'database_archive_sha256' => $database->archive_sha256,
                'database_archive_bytes' => (int) $database->archive_bytes,
                'database_content_sha256' => $database->content_sha256,
                'database_content_bytes' => (int) $database->content_bytes,
            ];
            $canonical = $this->canonicalJson($payload);
            $payloadHash = hash('sha256', $canonical);

            $existing = ReleaseBackupPairVerification::query()->where('release_update_plan_id', $locked->id)->first();
            if ($existing) {
                if ($existing->file_backup_id !== $file->id || $existing->database_backup_id !== $database->id
                    || $existing->release_id !== $plan->release_id
                    || $existing->release_version !== $plan->release_version
                    || $existing->file_archive_bytes !== $file->archive_bytes
                    || $existing->database_archive_bytes !== $database->archive_bytes
                    || $existing->database_content_sha256 !== $database->content_sha256
                    || $existing->database_content_bytes !== $database->content_bytes
                    || $existing->verifier_version !== '1.0'
                    || ! hash_equals($existing->file_archive_sha256, $file->archive_sha256)
                    || ! hash_equals($existing->database_archive_sha256, $database->archive_sha256)
                    || ! hash_equals($existing->verification_sha256, $payloadHash)) {
                    throw new RuntimeException('An immutable verification record exists but its snapshot no longer matches the verified backup pair.');
                }
                return $existing;
            }

            return ReleaseBackupPairVerification::query()->create([
                'verification_uuid' => (string) Str::uuid(),
                'release_update_plan_id' => $locked->id,
                'file_backup_id' => $file->id,
                'database_backup_id' => $database->id,
                'verified_by' => $user->id,
                'release_id' => $plan->release_id,
                'release_version' => $plan->release_version,
                'file_archive_sha256' => $file->archive_sha256,
                'file_archive_bytes' => $file->archive_bytes,
                'database_archive_sha256' => $database->archive_sha256,
                'database_archive_bytes' => $database->archive_bytes,
                'database_content_sha256' => $database->content_sha256,
                'database_content_bytes' => $database->content_bytes,
                'verification_sha256' => hash('sha256', $canonical),
                'verifier_version' => '1.0',
                'verified_at' => now(),
            ]);
        }, 3);
    }

    private function privateFile(string $relative, string $hash, int $bytes): string
    {
        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $candidate = $disk->path($relative);
        $real = realpath($candidate);
        $parent = realpath(dirname($candidate));
        if ($root === false || $real === false || $parent === false || is_link($candidate) || is_link(dirname($candidate))
            || ! is_file($real) || ! is_readable($real)
            || ! str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
            || ! str_starts_with($parent.DIRECTORY_SEPARATOR, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('A private backup file is missing or unsafe.');
        }
        $size = filesize($real);
        $actual = hash_file('sha256', $real);
        if (! is_int($size) || $size !== $bytes || ! is_string($actual) || ! hash_equals($hash, $actual)) {
            throw new RuntimeException('A private backup failed its archive SHA-256 or byte-length check.');
        }
        return $real;
    }

    private function currentHash(string $path): string|false
    {
        return is_file($path) && ! is_link($path) ? hash_file('sha256', $path) : false;
    }

    private function verifyZip(string $path, mixed $manifest, string $backupUuid, string $planUuid, string $releaseId, string $releaseVersion): void
    {
        if (! extension_loaded('zip') || ! is_array($manifest)
            || ($manifest['schema_version'] ?? null) !== 1
            || ($manifest['product'] ?? null) !== 'NEXORA GLOBAL FILE BACKUP'
            || ! array_is_list($manifest['files'] ?? null)
            || ($manifest['backup_id'] ?? null) !== $backupUuid
            || ($manifest['plan_id'] ?? null) !== $planUuid
            || ($manifest['release_id'] ?? null) !== $releaseId
            || ($manifest['release_version'] ?? null) !== $releaseVersion
            || ! is_array($manifest['files'] ?? null)) {
            throw new RuntimeException('The file backup manifest is invalid or ZIP support is unavailable.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The file backup ZIP cannot be opened.');
        }
        try {
            $maxFiles = max(1, (int) config('release.backup.max_files', 10000));
            $maxExpandedBytes = max(1, (int) config('release.backup.max_total_bytes', 2147483648));
            if (count($manifest['files']) > $maxFiles || $zip->numFiles !== count($manifest['files']) + 1) {
                throw new RuntimeException('The file backup ZIP has missing, unexpected or excessive entries.');
            }
            $declaredExpandedBytes = 0;
            foreach ($manifest['files'] as $entry) {
                if (! is_array($entry) || ! is_int($entry['size'] ?? null) || $entry['size'] < 0
                    || ! is_string($entry['sha256'] ?? null)
                    || ! preg_match('/^[a-f0-9]{64}$/i', $entry['sha256'])) {
                    throw new RuntimeException('The file backup manifest contains an invalid file size or SHA-256 digest.');
                }
                if ($entry['size'] > $maxExpandedBytes - $declaredExpandedBytes) {
                    throw new RuntimeException('The file backup exceeds its configured expanded-content verification limit.');
                }
                $declaredExpandedBytes += $entry['size'];
            }
            $canonicalManifest = $this->canonicalJson($manifest);
            $maxManifestBytes = max(1, (int) config('release.backup.max_manifest_bytes', 16777216));
            if (strlen($canonicalManifest) > $maxManifestBytes) {
                throw new RuntimeException('The file backup manifest exceeds its configured verification limit.');
            }
            $manifestStat = $zip->statName('backup-manifest.json');
            if (! is_array($manifestStat) || (int) ($manifestStat['size'] ?? -1) !== strlen($canonicalManifest)
                || (int) ($manifestStat['size'] ?? PHP_INT_MAX) > $maxManifestBytes) {
                throw new RuntimeException('The embedded file backup manifest has an invalid or excessive size.');
            }
            $manifestStream = $zip->getStream('backup-manifest.json');
            if (! is_resource($manifestStream)) {
                throw new RuntimeException('The embedded file backup manifest cannot be read.');
            }
            $manifestContext = hash_init('sha256');
            $manifestBytes = 0;
            try {
                while (! feof($manifestStream)) {
                    $chunk = fread($manifestStream, 65536);
                    if ($chunk === false || ($chunk === '' && ! feof($manifestStream))) {
                        throw new RuntimeException('The embedded file backup manifest could not be streamed.');
                    }
                    if ($chunk !== '') {
                        $chunkBytes = strlen($chunk);
                        if ($chunkBytes > $maxManifestBytes - $manifestBytes
                            || $chunkBytes > strlen($canonicalManifest) - $manifestBytes) {
                            throw new RuntimeException('The embedded file backup manifest exceeds its verification limit.');
                        }
                        $manifestBytes += $chunkBytes;
                        hash_update($manifestContext, $chunk);
                    }
                }
            } finally {
                fclose($manifestStream);
            }
            if ($manifestBytes !== strlen($canonicalManifest)
                || ! hash_equals(hash('sha256', $canonicalManifest), hash_final($manifestContext))) {
                throw new RuntimeException('The embedded file backup manifest does not match the database record.');
            }
            $seen = [];
            $archiveNames = [];
            $expectedNames = ['backup-manifest.json' => true];
            $verifiedExpandedBytes = 0;
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entryName = $zip->getNameIndex($index);
                if (! is_string($entryName) || isset($archiveNames[strtolower($entryName)])) {
                    throw new RuntimeException('The file backup ZIP contains duplicate or invalid entry names.');
                }
                $archiveNames[strtolower($entryName)] = true;
                if ($zip->getExternalAttributesIndex($index, $opsys, $attributes)
                    && $opsys === ZipArchive::OPSYS_UNIX) {
                    $kind = (($attributes >> 16) & 0170000);
                    if ($kind !== 0 && $kind !== 0100000) {
                        throw new RuntimeException('The file backup ZIP contains a symlink or unsupported special entry.');
                    }
                }
            }
            foreach ($manifest['files'] as $entry) {
                if (! is_array($entry)) {
                    throw new RuntimeException('The file backup manifest contains an invalid file entry.');
                }
                $name = $entry['path'] ?? null;
                if (! is_string($name) || ! $this->isSafeBackupPath($name)) {
                    throw new RuntimeException('The file backup manifest contains an unsafe or protected path.');
                }
                $key = strtolower($name);
                if (isset($seen[$key])) {
                    throw new RuntimeException('The file backup manifest contains duplicate paths.');
                }
                $seen[$key] = true;
                $entryName = 'files/'.$name;
                $expectedNames[strtolower($entryName)] = true;
                $stat = $zip->statName($entryName);
                if (! is_array($stat) || (int) ($stat['size'] ?? -1) !== $entry['size']) {
                    throw new RuntimeException('A file backup entry is missing or has an invalid size.');
                }
                $stream = $zip->getStream($entryName);
                if (! is_resource($stream)) {
                    throw new RuntimeException('A file backup entry cannot be read.');
                }
                $ctx = hash_init('sha256');
                $bytes = 0;
                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, 1048576);
                        if ($chunk === false) {
                            throw new RuntimeException('A file backup entry could not be streamed.');
                        }
                        if ($chunk !== '') {
                            $chunkBytes = strlen($chunk);
                            if ($chunkBytes > $entry['size'] - $bytes
                                || $chunkBytes > $maxExpandedBytes - $verifiedExpandedBytes) {
                                throw new RuntimeException('The file backup exceeds its configured expanded-content verification limit.');
                            }
                            $bytes += $chunkBytes;
                            $verifiedExpandedBytes += $chunkBytes;
                            hash_update($ctx, $chunk);
                        }
                    }
                } finally {
                    fclose($stream);
                }
                if ($bytes !== (int) $entry['size'] || ! is_string($entry['sha256'] ?? null)
                    || ! hash_equals($entry['sha256'], hash_final($ctx))) {
                    throw new RuntimeException('A file backup entry failed its size or SHA-256 check.');
                }
            }
            if (count($archiveNames) !== count($expectedNames)
                || array_diff_key($archiveNames, $expectedNames) !== []
                || array_diff_key($expectedNames, $archiveNames) !== []) {
                throw new RuntimeException('The file backup ZIP contains unexpected or missing archive entries.');
            }
        } finally {
            $zip->close();
        }
    }

    private function isSafeBackupPath(string $path): bool
    {
        if ($path === '' || strlen($path) > 1024 || str_contains($path, chr(92))
            || str_contains($path, chr(0)) || preg_match('/[\\x00-\\x1F\\x7F]/', $path)
            || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            return false;
        }

        $segments = explode('/', $path);
        if (in_array('', $segments, true) || in_array('.', $segments, true) || in_array('..', $segments, true)) {
            return false;
        }
        foreach ($segments as $segment) {
            $lowerSegment = strtolower($segment);
            if (str_starts_with($lowerSegment, '.env') || in_array($lowerSegment, ['.htaccess', '.user.ini'], true)) {
                return false;
            }
        }

        $lower = strtolower($path);
        foreach (['.env', '.htaccess', '.user.ini', 'public/.htaccess', 'storage', 'public/storage', 'public/uploads',
            'bootstrap/cache', 'vendor', 'config', 'database/sql', 'deploy/cpanel'] as $protected) {
            if ($lower === $protected || str_starts_with($lower, $protected.'/')) {
                return false;
            }
        }

        return true;
    }

    private function validDatabaseTableInventory(array $manifest): bool
    {
        $tables = $manifest['tables'] ?? null;
        if (! is_array($tables) || ! array_is_list($tables)) {
            return false;
        }

        $names = [];
        $rows = 0;
        foreach ($tables as $table) {
            if (! is_array($table) || ! is_string($table['name'] ?? null) || $table['name'] === ''
                || strtolower((string) ($table['engine'] ?? '')) !== 'innodb'
                || ! is_int($table['rows'] ?? null) || $table['rows'] < 0) {
                return false;
            }
            $key = strtolower($table['name']);
            if (isset($names[$key])) {
                return false;
            }
            $names[$key] = true;
            $rows += $table['rows'];
        }

        return count($tables) === (int) ($manifest['table_count'] ?? -1)
            && $rows === (int) ($manifest['row_count'] ?? -1);
    }

    private function verifyGzip(string $path): array
    {
        if (! function_exists('inflate_init') || ! function_exists('inflate_add')
            || ! function_exists('inflate_get_status') || ! function_exists('inflate_get_read_len')) {
            throw new RuntimeException('PHP zlib streaming inflate support is required to verify the database backup.');
        }

        $input = fopen($path, 'rb');
        if ($input === false) {
            throw new RuntimeException('The database GZIP archive cannot be opened.');
        }

        $context = inflate_init(ZLIB_ENCODING_GZIP);
        if ($context === false) {
            fclose($input);
            throw new RuntimeException('The database GZIP verifier could not be initialized.');
        }

        $ctx = hash_init('sha256');
        $contentBytes = 0;
        $archiveBytes = 0;
        $maxContentBytes = max(1, (int) config('release.database_backup.max_total_bytes', 2147483648));
        try {
            while (! feof($input)) {
                $chunk = fread($input, 4096);
                if ($chunk === false) {
                    throw new RuntimeException('The database GZIP archive could not be read.');
                }
                if ($chunk === '') {
                    if (! feof($input)) {
                        throw new RuntimeException('The database GZIP archive ended unexpectedly.');
                    }
                    break;
                }

                $archiveBytes += strlen($chunk);
                $decoded = inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);
                if ($decoded === false) {
                    throw new RuntimeException('The database GZIP archive is malformed or truncated.');
                }
                $contentBytes += strlen($decoded);
                if ($contentBytes > $maxContentBytes) {
                    throw new RuntimeException('The decompressed database backup exceeds the configured verification limit.');
                }
                hash_update($ctx, $decoded);
            }

            // gzread() can silently accept a missing/truncated gzip trailer. The
            // streaming inflater must report the end marker and consume every byte.
            if (inflate_get_status($context) !== ZLIB_STREAM_END
                || inflate_get_read_len($context) !== $archiveBytes) {
                throw new RuntimeException('The database GZIP archive is truncated, malformed, or has trailing data.');
            }
        } finally {
            fclose($input);
        }

        return [hash_final($ctx), $contentBytes];
    }

    private function canonicalJson(array $value): string
    {
        $sort = function (array $items) use (&$sort): array {
            if (! array_is_list($items)) {
                ksort($items, SORT_STRING);
            }
            foreach ($items as $key => $item) {
                if (is_array($item)) {
                    $items[$key] = $sort($item);
                }
            }
            return $items;
        };
        return json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
