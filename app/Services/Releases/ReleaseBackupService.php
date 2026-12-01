<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseBackup;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

class ReleaseBackupService
{
    public function create(string $planUuid, User $user): ReleaseBackup
    {
        if (! extension_loaded('zip')) {
            throw new RuntimeException('PHP ext-zip is required to create a verified private backup.');
        }

        $relativeArchive = null;
        try {
            return DB::transaction(function () use ($planUuid, $user, &$relativeArchive): ReleaseBackup {
                $plan = ReleaseUpdatePlan::query()
                    ->where('plan_uuid', $planUuid)
                    ->where('created_by', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (in_array($plan->status, ['backed_up', 'fully_backed_up'], true)) {
                    $existing = $plan->backup;
                    if (! $existing || $existing->status !== 'verified'
                        || $existing->storage_path !== 'release-backups/'.$existing->backup_uuid.'.zip') {
                        throw new RuntimeException('The existing verified backup record is missing or unsafe.');
                    }
                    $existingPath = Storage::disk('local')->path($existing->storage_path);
                    $existingHash = is_file($existingPath) && ! is_link($existingPath) ? hash_file('sha256', $existingPath) : false;
                    if (! is_string($existingHash) || ! hash_equals($existing->archive_sha256, $existingHash)) {
                        throw new RuntimeException('The previously verified private backup is missing or has changed.');
                    }
                    return $existing;
                }
                if ($plan->status !== 'ready') {
                    throw new InvalidArgumentException('Only a freshly revalidated release plan can be backed up.');
                }
                if ($plan->expires_at->isPast()) {
                    throw new InvalidArgumentException('The release plan has expired. Create and revalidate a new plan.');
                }
                if (! is_array($plan->preview) || ! is_array($plan->preview['changes'] ?? null)) {
                    throw new RuntimeException('The immutable release operation snapshot is missing.');
                }

                $root = realpath(base_path());
                if ($root === false || is_link(base_path())) {
                    throw new RuntimeException('The live application root cannot be resolved safely.');
                }
                $root = rtrim($root, DIRECTORY_SEPARATOR);

                $backupUuid = (string) Str::uuid();
                $relativeArchive = 'release-backups/'.$backupUuid.'.zip';
                $disk = Storage::disk('local');
                $disk->makeDirectory('release-backups');
                $absoluteArchive = $disk->path($relativeArchive);
                $parent = dirname($absoluteArchive);
                $privateRoot = realpath($disk->path(''));
                $resolvedParent = realpath($parent);
                if ($privateRoot === false || $resolvedParent === false || is_link($parent)
                    || ! is_dir($parent)
                    || ! str_starts_with($resolvedParent.DIRECTORY_SEPARATOR, rtrim($privateRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException('The private backup directory is missing or unsafe.');
                }

                $files = [];
                $totalSourceBytes = 0;
                $seen = [];
                foreach ($plan->preview['changes'] as $change) {
                    if (! is_array($change) || ! is_string($change['path'] ?? null) || ! is_string($change['action'] ?? null)) {
                        throw new RuntimeException('The saved release operation snapshot is malformed.');
                    }
                    $path = $change['path'];
                    $normalized = strtolower($path);
                    if (isset($seen[$normalized])) {
                        throw new RuntimeException("The saved release plan contains a duplicate path [{$path}].");
                    }
                    $seen[$normalized] = true;
                    $this->assertSafeRelativePath($path);
                    $file = $this->assertOperationState($root, $change);
                    if ($file !== null) {
                        $files[] = $file;
                        $totalSourceBytes += $file['size'];
                        if (count($files) > max(1, (int) config('release.backup.max_files', 10000))
                            || $totalSourceBytes > max(1, (int) config('release.backup.max_total_bytes', 2147483648))) {
                            throw new RuntimeException('The required file backup exceeds configured file-count or size limits.');
                        }
                    }
                }
                $availableBytes = disk_free_space($parent);
                if (is_float($availableBytes) || is_int($availableBytes)) {
                    if ($availableBytes < $totalSourceBytes + 16 * 1024 * 1024) {
                        throw new RuntimeException('Insufficient reported free disk space for a safe private file backup.');
                    }
                }

                $backupManifest = [
                    'schema_version' => 1,
                    'product' => 'NEXORA GLOBAL FILE BACKUP',
                    'backup_id' => $backupUuid,
                    'plan_id' => $plan->plan_uuid,
                    'release_id' => $plan->release_id,
                    'release_version' => $plan->release_version,
                    'created_at' => now()->toIso8601String(),
                    'files' => $files,
                ];
                $manifestJson = $this->canonicalJson($backupManifest);

                $zip = new ZipArchive();
                if ($zip->open($absoluteArchive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                    throw new RuntimeException('Unable to create the private backup archive.');
                }
                foreach ($files as $file) {
                    $target = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file['path']);
                    if (! $zip->addFile($target, 'files/'.$file['path'])) {
                        $zip->close();
                        throw new RuntimeException("Unable to add a live file to the backup [{$file['path']}].");
                    }
                }
                $manifestAdded = $zip->addFromString('backup-manifest.json', $manifestJson);
                $archiveClosed = $zip->close();
                if (! $manifestAdded || ! $archiveClosed) {
                    throw new RuntimeException('Unable to finalize the private backup archive.');
                }
                @chmod($absoluteArchive, 0600);

                $this->verifyArchive($absoluteArchive, $backupManifest, $manifestJson);

                foreach ($plan->preview['changes'] as $change) {
                    $this->assertOperationState($root, $change);
                }

                $archiveHash = hash_file('sha256', $absoluteArchive);
                $archiveBytes = filesize($absoluteArchive);
                if (! is_string($archiveHash) || ! is_int($archiveBytes) || $archiveBytes < 1) {
                    throw new RuntimeException('Unable to verify the completed private backup archive.');
                }

                $backup = ReleaseBackup::query()->create([
                    'backup_uuid' => $backupUuid,
                    'release_update_plan_id' => $plan->id,
                    'created_by' => $user->id,
                    'status' => 'verified',
                    'storage_path' => $relativeArchive,
                    'archive_sha256' => $archiveHash,
                    'archive_bytes' => $archiveBytes,
                    'file_count' => count($files),
                    'manifest' => $backupManifest,
                    'verified_at' => now(),
                ]);
                $plan->update(['status' => 'backed_up']);

                return $backup;
            }, 3);
        } catch (Throwable $exception) {
            if ($relativeArchive !== null) {
                Storage::disk('local')->delete($relativeArchive);
            }
            throw $exception;
        }
    }

    private function verifyArchive(string $archivePath, array $manifest, string $manifestJson): void
    {
        if (is_link($archivePath) || ! is_file($archivePath) || ! is_readable($archivePath)) {
            throw new RuntimeException('The private backup archive is missing or unsafe.');
        }
        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            throw new RuntimeException('The private backup archive cannot be reopened.');
        }
        try {
            $storedManifest = $zip->getFromName('backup-manifest.json');
            if (! is_string($storedManifest) || ! hash_equals(hash('sha256', $manifestJson), hash('sha256', $storedManifest))) {
                throw new RuntimeException('The backup manifest did not survive archive verification.');
            }
            if ($zip->numFiles !== count($manifest['files']) + 1) {
                throw new RuntimeException('The backup archive contains a missing or unexpected entry.');
            }
            foreach ($manifest['files'] as $file) {
                $entry = 'files/'.$file['path'];
                $stat = $zip->statName($entry);
                if (! is_array($stat) || (int) ($stat['size'] ?? -1) !== $file['size']) {
                    throw new RuntimeException("A backup entry is missing or has the wrong size [{$file['path']}].");
                }
                $stream = $zip->getStream($entry);
                if (! is_resource($stream)) {
                    throw new RuntimeException("Unable to read a backup entry [{$file['path']}].");
                }
                $context = hash_init('sha256');
                $bytes = 0;
                try {
                    while (! feof($stream)) {
                        $chunk = fread($stream, 1024 * 1024);
                        if ($chunk === false) {
                            throw new RuntimeException("Unable to verify a backup entry [{$file['path']}].");
                        }
                        if ($chunk === '') {
                            continue;
                        }
                        $bytes += strlen($chunk);
                        hash_update($context, $chunk);
                    }
                } finally {
                    fclose($stream);
                }
                if ($bytes !== $file['size'] || ! hash_equals($file['sha256'], hash_final($context))) {
                    throw new RuntimeException("A backup entry failed its SHA-256 verification [{$file['path']}].");
                }
            }
        } finally {
            $zip->close();
        }
    }


    /**
     * Re-check every operation, not just files copied into the archive. New,
     * unchanged and already-missing paths must still match the approved plan.
     */
    private function assertOperationState(string $root, array $change): ?array
    {
        $path = $change['path'];
        $action = $change['action'];
        $target = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
        $this->assertSafeLiveParents($root, $path, in_array($action, ['add', 'delete_missing'], true));

        if (is_link($target)) {
            throw new RuntimeException("A live release target became a symbolic link [{$path}].");
        }

        if ($action === 'add' || $action === 'delete_missing') {
            if (file_exists($target)) {
                throw new RuntimeException("The live path changed after preflight; create a new plan [{$path}].");
            }
            return null;
        }

        if (! in_array($action, ['replace', 'delete', 'unchanged'], true)) {
            throw new RuntimeException("Unsupported release operation [{$action}].");
        }
        $this->assertSafeLiveFile($root, $target, $path);
        $size = filesize($target);
        $hash = hash_file('sha256', $target);
        if (! is_int($size) || ! is_string($hash)
            || $size !== (int) ($change['current_size'] ?? -1)
            || ! hash_equals((string) ($change['current_sha256'] ?? ''), $hash)) {
            throw new RuntimeException("The live file changed after preflight; create a new plan [{$path}].");
        }

        if ($action === 'unchanged') {
            return null;
        }

        $mode = fileperms($target);
        $mtime = filemtime($target);
        if (! is_int($mode) || ! is_int($mtime)) {
            throw new RuntimeException("Unable to read live file metadata [{$path}].");
        }

        return [
            'path' => $path,
            'size' => $size,
            'sha256' => $hash,
            'mode' => $mode & 0777,
            'mtime' => $mtime,
            'action' => $action,
        ];
    }

    private function assertSafeLiveParents(string $root, string $relative, bool $allowMissing): void
    {
        $segments = explode('/', $relative);
        array_pop($segments);
        $parent = $root;
        $missing = false;
        foreach ($segments as $segment) {
            $parent .= DIRECTORY_SEPARATOR.$segment;
            if (is_link($parent)) {
                throw new RuntimeException("A live target parent is a symbolic link [{$relative}].");
            }
            if (! file_exists($parent)) {
                if ($allowMissing) {
                    $missing = true;
                    continue;
                }
                throw new RuntimeException("A live target parent is missing [{$relative}].");
            }
            if ($missing || ! is_dir($parent)) {
                throw new RuntimeException("A live target parent is not a directory [{$relative}].");
            }
            $resolved = realpath($parent);
            if ($resolved === false || ! str_starts_with($resolved.DIRECTORY_SEPARATOR, $root.DIRECTORY_SEPARATOR)) {
                throw new RuntimeException("A live target parent escapes the application root [{$relative}].");
            }
        }
    }


    private function assertSafeLiveFile(string $root, string $target, string $relative): void
    {
        $segments = explode('/', $relative);
        array_pop($segments);
        $parent = $root;
        foreach ($segments as $segment) {
            $parent .= DIRECTORY_SEPARATOR.$segment;
            if (is_link($parent) || ! is_dir($parent)) {
                throw new RuntimeException("A live backup path is missing or unsafe [{$relative}].");
            }
            $resolved = realpath($parent);
            if ($resolved === false || ! str_starts_with($resolved.DIRECTORY_SEPARATOR, $root.DIRECTORY_SEPARATOR)) {
                throw new RuntimeException("A live backup path escapes the application root [{$relative}].");
            }
        }
        if (is_link($target) || ! is_file($target) || ! is_readable($target)) {
            throw new RuntimeException("A live backup target is not a readable regular file [{$relative}].");
        }
        $resolved = realpath($target);
        if ($resolved === false || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException("A live backup target escapes the application root [{$relative}].");
        }
    }

    private function assertSafeRelativePath(string $path): void
    {
        if ($path === '' || strlen($path) > 1024 || str_contains($path, '\\') || str_contains($path, "\0")
            || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)
            || in_array('.', explode('/', $path), true) || in_array('..', explode('/', $path), true)
            || in_array(strtolower($path), ['manifest.json', '.htaccess', '.user.ini'], true)) {
            throw new RuntimeException('The saved release plan contains an unsafe backup path.');
        }
        $lower = strtolower($path);
        foreach (['.env', 'storage/', 'public/storage/', 'public/uploads/', 'bootstrap/cache/', 'vendor/', 'config/', 'database/sql/', 'deploy/cpanel/'] as $protected) {
            if ($lower === rtrim($protected, '/') || str_starts_with($lower, $protected)) {
                throw new RuntimeException('The saved release plan contains a protected backup path.');
            }
        }
    }

    private function canonicalJson(array $value): string
    {
        return json_encode($this->sortRecursively($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function sortRecursively(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->sortRecursively($item), $value);
        }
        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->sortRecursively($item);
        }
        return $value;
    }
}
