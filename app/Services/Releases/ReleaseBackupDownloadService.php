<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseBackup;
use App\Models\ReleaseDatabaseBackup;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use RuntimeException;

class ReleaseBackupDownloadService
{
    public function fileBackup(string $planUuid, User $user): BinaryFileResponse
    {
        $plan = $this->ownedPlan($planUuid, $user);
        $backup = $plan->backup;
        if (! $backup || $backup->status !== 'verified'
            || $backup->storage_path !== 'release-backups/'.$backup->backup_uuid.'.zip') {
            abort(404);
        }

        $path = $this->verifiedPrivateFile(
            $backup->storage_path,
            $backup->archive_sha256,
            $backup->archive_bytes,
        );

        return response()->download($path, 'nexora-file-backup-'.$backup->backup_uuid.'.zip', [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function databaseBackup(string $planUuid, User $user): BinaryFileResponse
    {
        $plan = $this->ownedPlan($planUuid, $user);
        $backup = $plan->databaseBackup;
        if (! $backup || $backup->status !== 'verified'
            || $backup->storage_path !== 'release-database-backups/'.$backup->backup_uuid.'.sql.gz') {
            abort(404);
        }

        $path = $this->verifiedPrivateFile(
            $backup->storage_path,
            $backup->archive_sha256,
            $backup->archive_bytes,
        );

        return response()->download($path, 'nexora-database-backup-'.$backup->backup_uuid.'.sql.gz', [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function ownedPlan(string $uuid, User $user): ReleaseUpdatePlan
    {
        return ReleaseUpdatePlan::query()
            ->where('plan_uuid', $uuid)
            ->where('created_by', $user->id)
            ->firstOrFail();
    }

    private function verifiedPrivateFile(string $relativePath, string $expectedHash, int $expectedBytes): string
    {
        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $candidate = $disk->path($relativePath);
        $real = realpath($candidate);
        $parent = realpath(dirname($candidate));

        if ($root === false || $real === false || $parent === false
            || is_link($candidate) || is_link(dirname($candidate))
            || ! is_file($real) || ! is_readable($real)
            || ! str_starts_with($real, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
            || ! str_starts_with($parent.DIRECTORY_SEPARATOR, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The private backup file is missing or unsafe.');
        }

        $size = filesize($real);
        $hash = hash_file('sha256', $real);
        if (! is_int($size) || $size !== $expectedBytes || ! is_string($hash)
            || ! hash_equals($expectedHash, $hash)) {
            throw new RuntimeException('The private backup failed its integrity check and cannot be downloaded.');
        }

        return $real;
    }
}
