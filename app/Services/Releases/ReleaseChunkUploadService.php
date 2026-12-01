<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseUpload;
use App\Models\ReleaseUploadChunk;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class ReleaseChunkUploadService
{
    public function start(array $data, User $user): ReleaseUpload
    {
        $limits = config('release.upload', []);
        $totalBytes = (int) $data['total_bytes'];
        $chunkBytes = (int) $data['chunk_bytes'];
        $maxTotal = (int) ($limits['max_total_bytes'] ?? 2147483648);
        $maxChunk = (int) ($limits['max_chunk_bytes'] ?? 1048576);
        $maxChunks = (int) ($limits['max_chunks'] ?? 2048);

        if ($totalBytes < 1 || $totalBytes > $maxTotal || $chunkBytes < 1 || $chunkBytes > $maxChunk) {
            throw new InvalidArgumentException('Requested release upload size is outside configured limits.');
        }
        $chunkCount = (int) ceil($totalBytes / $chunkBytes);
        if ($chunkCount < 1 || $chunkCount > $maxChunks || (int) $data['chunk_count'] !== $chunkCount) {
            throw new InvalidArgumentException('Chunk count does not match the declared total and chunk size.');
        }
        $sha256 = strtolower((string) $data['sha256']);
        if (! preg_match('/^[a-f0-9]{64}$/', $sha256)) {
            throw new InvalidArgumentException('A lowercase SHA-256 digest is required.');
        }

        return ReleaseUpload::query()->create([
            'upload_uuid' => (string) Str::uuid(),
            'uploaded_by' => $user->id,
            'status' => 'uploading',
            'original_name' => $this->safeDisplayName((string) $data['original_name']),
            'total_bytes' => $totalBytes,
            'chunk_bytes' => $chunkBytes,
            'chunk_count' => $chunkCount,
            'expected_sha256' => $sha256,
            'expires_at' => now()->addMinutes((int) ($limits['ttl_minutes'] ?? 1440)),
        ]);
    }

    public function receive(string $uuid, int $index, UploadedFile $file, string $expectedHash): ReleaseUpload
    {
        $expectedHash = strtolower($expectedHash);
        if (! preg_match('/^[a-f0-9]{64}$/', $expectedHash)) {
            throw new InvalidArgumentException('A lowercase chunk SHA-256 digest is required.');
        }

        $actualBytes = $file->getSize();
        $actualHash = hash_file('sha256', $file->getRealPath());
        if (! is_int($actualBytes) || ! is_string($actualHash) || ! hash_equals($expectedHash, $actualHash)) {
            throw new InvalidArgumentException('Chunk size or SHA-256 validation failed.');
        }

        return DB::transaction(function () use ($uuid, $index, $file, $expectedHash, $actualBytes): ReleaseUpload {
            $upload = ReleaseUpload::query()->where('upload_uuid', $uuid)->lockForUpdate()->firstOrFail();
            $this->assertUploadOpen($upload);
            if ($index < 0 || $index >= $upload->chunk_count) {
                throw new InvalidArgumentException('Chunk index is outside the declared upload.');
            }

            $requiredBytes = $index === $upload->chunk_count - 1
                ? $upload->total_bytes - ($upload->chunk_bytes * ($upload->chunk_count - 1))
                : $upload->chunk_bytes;
            if ($actualBytes !== $requiredBytes) {
                throw new InvalidArgumentException('Chunk byte length does not match its expected position.');
            }

            $existing = $upload->chunks()->where('chunk_index', $index)->first();
            if ($existing) {
                if ($existing->chunk_bytes === $actualBytes && hash_equals($existing->sha256, $expectedHash)) {
                    return $upload->refresh();
                }
                throw new InvalidArgumentException('A different chunk already occupies this index.');
            }

            $relativePath = "release-staging/{$upload->upload_uuid}/chunks/{$index}.part";
            $storedPath = $file->storeAs(dirname($relativePath), basename($relativePath), 'local');
            if (! is_string($storedPath)) {
                throw new RuntimeException('Unable to store release upload chunk privately.');
            }

            try {
                $upload->chunks()->create([
                    'chunk_index' => $index,
                    'chunk_bytes' => $actualBytes,
                    'sha256' => $expectedHash,
                    'storage_path' => $storedPath,
                ]);
                $upload->increment('received_chunks');
                $upload->increment('received_bytes', $actualBytes);
            } catch (Throwable $exception) {
                Storage::disk('local')->delete($storedPath);
                throw $exception;
            }

            return $upload->refresh();
        });
    }

    public function complete(string $uuid, ReleaseArchiveInspector $inspector): ReleaseUpload
    {
        $directory = "release-staging/{$uuid}";
        $absoluteDirectory = Storage::disk('local')->path($directory);
        if (is_link($absoluteDirectory)) {
            throw new RuntimeException('The private release staging directory cannot be a symbolic link.');
        }
        Storage::disk('local')->makeDirectory($directory);
        $lockPath = Storage::disk('local')->path("{$directory}/assembly.lock");
        if (is_link($lockPath)) {
            throw new RuntimeException('The private release assembly lock cannot be a symbolic link.');
        }
        $lock = fopen($lockPath, 'c+b');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the private release assembly lock.');
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Unable to acquire the private release assembly lock.');
            }

            return $this->completeUnlocked($uuid, $inspector);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function completeUnlocked(string $uuid, ReleaseArchiveInspector $inspector): ReleaseUpload
    {
        $upload = DB::transaction(function () use ($uuid): ReleaseUpload {
            $record = ReleaseUpload::query()->where('upload_uuid', $uuid)->lockForUpdate()->firstOrFail();
            $this->assertUploadOpen($record);
            if ($record->received_chunks !== $record->chunk_count || $record->received_bytes !== $record->total_bytes) {
                throw new InvalidArgumentException('The release upload is incomplete.');
            }
            $record->update(['status' => 'assembling']);
            return $record->load('chunks');
        });

        $archivePath = "release-staging/{$upload->upload_uuid}/package.zip";
        $absolutePath = Storage::disk('local')->path($archivePath);
        $directory = dirname($absolutePath);
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            $this->markRejected($upload, $archivePath);
            throw new RuntimeException('Unable to create private release staging directory.');
        }

        $output = fopen($absolutePath, 'xb');
        if ($output === false) {
            $this->markRejected($upload, $archivePath);
            throw new RuntimeException('Unable to create assembled release archive.');
        }

        $context = hash_init('sha256');
        $written = 0;
        try {
            $chunks = $upload->chunks->sortBy('chunk_index');
            foreach ($chunks as $expectedIndex => $chunk) {
                if ($chunk->chunk_index !== $expectedIndex) {
                    throw new InvalidArgumentException('Release upload contains a missing or reordered chunk.');
                }
                $input = Storage::disk('local')->readStream($chunk->storage_path);
                if (! is_resource($input)) {
                    throw new RuntimeException('A previously received release chunk is unavailable.');
                }
                try {
                    while (! feof($input)) {
                        $buffer = fread($input, 1024 * 1024);
                        if ($buffer === false) {
                            throw new RuntimeException('Unable to read a staged release chunk.');
                        }
                        if ($buffer === '') {
                            break;
                        }
                        $length = strlen($buffer);
                        if ($written > $upload->total_bytes - $length) {
                            throw new InvalidArgumentException('Assembled release archive exceeds declared size.');
                        }
                        if (fwrite($output, $buffer) !== $length) {
                            throw new RuntimeException('Unable to write assembled release archive.');
                        }
                        hash_update($context, $buffer);
                        $written += $length;
                    }
                } finally {
                    fclose($input);
                }
            }
        } catch (Throwable $exception) {
            fclose($output);
            $this->markRejected($upload, $archivePath);
            throw $exception;
        }
        fclose($output);

        $actualHash = hash_final($context);
        if ($written !== $upload->total_bytes || ! hash_equals($upload->expected_sha256, $actualHash)) {
            $this->markRejected($upload, $archivePath);
            throw new InvalidArgumentException('Assembled archive size or SHA-256 does not match the upload declaration.');
        }

        try {
            $manifest = $inspector->inspect($absolutePath);
        } catch (Throwable $exception) {
            $this->markRejected($upload, $archivePath);
            throw $exception;
        }

        $verified = DB::transaction(function () use ($upload, $archivePath, $manifest): ReleaseUpload {
            $record = ReleaseUpload::query()->whereKey($upload->id)->lockForUpdate()->firstOrFail();
            if ($record->status !== 'assembling') {
                throw new RuntimeException('Release upload state changed during verification.');
            }
            $record->update([
                'status' => 'verified',
                'archive_path' => $archivePath,
                'verified_manifest' => $manifest,
                'verified_at' => now(),
            ]);
            return $record->refresh();
        });
        Storage::disk('local')->deleteDirectory("release-staging/{$upload->upload_uuid}/chunks");

        return $verified;
    }


    /**
     * Recover stale assembly sessions after a PHP process was interrupted.
     * The same per-upload flock is held by complete(), so a slow live assembly
     * is never mistaken for a dead one, regardless of its duration.
     *
     * @return array{recovered:int,rejected:int,skipped:int}
     */
    public function recoverInterruptedAssemblies(ReleaseArchiveInspector $inspector, int $limit = 20, int $staleMinutes = 15): array
    {
        $cutoff = now()->subMinutes(max(1, $staleMinutes));
        $uuids = ReleaseUpload::query()
            ->where('status', 'assembling')
            ->where('updated_at', '<=', $cutoff)
            ->orderBy('updated_at')
            ->limit(max(1, min($limit, 100)))
            ->pluck('upload_uuid');

        $result = ['recovered' => 0, 'rejected' => 0, 'skipped' => 0];

        foreach ($uuids as $uuid) {
            $directory = "release-staging/{$uuid}";
            $absoluteDirectory = Storage::disk('local')->path($directory);
            if (is_link($absoluteDirectory)) {
                $rejected = DB::transaction(function () use ($uuid): bool {
                    $record = ReleaseUpload::query()->where('upload_uuid', $uuid)->lockForUpdate()->first();
                    if (! $record || $record->status !== 'assembling') {
                        return false;
                    }
                    $record->update(['status' => 'rejected']);
                    return true;
                });
                $result[$rejected ? 'rejected' : 'skipped']++;
                continue;
            }
            if (! is_dir($absoluteDirectory)) {
                Storage::disk('local')->makeDirectory($directory);
            }
            $lockPath = Storage::disk('local')->path("{$directory}/assembly.lock");
            if (is_link($lockPath)) {
                $rejected = DB::transaction(function () use ($uuid): bool {
                    $record = ReleaseUpload::query()->where('upload_uuid', $uuid)->lockForUpdate()->first();
                    if (! $record || $record->status !== 'assembling') {
                        return false;
                    }
                    $record->update(['status' => 'rejected']);
                    return true;
                });
                $result[$rejected ? 'rejected' : 'skipped']++;
                continue;
            }
            $lock = @fopen($lockPath, 'c+b');
            if ($lock === false) {
                $result['skipped']++;
                continue;
            }

            try {
                if (! flock($lock, LOCK_EX | LOCK_NB)) {
                    $result['skipped']++;
                    continue;
                }

                $upload = ReleaseUpload::query()->where('upload_uuid', $uuid)->first();
                if (! $upload || $upload->status !== 'assembling' || $upload->updated_at->gt($cutoff)) {
                    $result['skipped']++;
                    continue;
                }

                $archivePath = "{$directory}/package.zip";
                $absolutePath = Storage::disk('local')->path($archivePath);
                try {
                    if (is_link($absolutePath) || ! is_file($absolutePath) || ! is_readable($absolutePath)) {
                        throw new RuntimeException('Interrupted release archive is missing or unsafe.');
                    }
                    $bytes = filesize($absolutePath);
                    $hash = hash_file('sha256', $absolutePath);
                    if ($bytes !== $upload->total_bytes || ! is_string($hash) || ! hash_equals($upload->expected_sha256, $hash)) {
                        throw new RuntimeException('Interrupted release archive size or SHA-256 does not match.');
                    }

                    $manifest = $inspector->inspect($absolutePath);
                    $updated = DB::transaction(function () use ($upload, $archivePath, $manifest): bool {
                        $record = ReleaseUpload::query()->whereKey($upload->id)->lockForUpdate()->first();
                        if (! $record || $record->status !== 'assembling') {
                            return false;
                        }
                        $record->update([
                            'status' => 'verified',
                            'archive_path' => $archivePath,
                            'verified_manifest' => $manifest,
                            'verified_at' => now(),
                        ]);
                        return true;
                    });

                    if ($updated) {
                        Storage::disk('local')->deleteDirectory("{$directory}/chunks");
                        $result['recovered']++;
                    } else {
                        $result['skipped']++;
                    }
                } catch (Throwable) {
                    $rejected = DB::transaction(function () use ($upload): bool {
                        $record = ReleaseUpload::query()->whereKey($upload->id)->lockForUpdate()->first();
                        if (! $record || $record->status !== 'assembling') {
                            return false;
                        }
                        $record->update(['status' => 'rejected']);
                        return true;
                    });

                    if ($rejected) {
                        Storage::disk('local')->delete("{$directory}/package.zip");
                        Storage::disk('local')->deleteDirectory("{$directory}/chunks");
                        $result['rejected']++;
                    } else {
                        $result['skipped']++;
                    }
                }
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }

        return $result;
    }

    public function pruneExpired(int $limit = 100): int
    {
        $uuids = ReleaseUpload::query()
            ->whereIn('status', ['uploading', 'expired'])
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit(max(1, min($limit, 500)))
            ->pluck('upload_uuid');

        $pruned = 0;
        foreach ($uuids as $uuid) {
            $expired = DB::transaction(function () use ($uuid): ?ReleaseUpload {
                $record = ReleaseUpload::query()->where('upload_uuid', $uuid)->lockForUpdate()->first();
                if (! $record || ! in_array($record->status, ['uploading', 'expired'], true) || $record->expires_at->isFuture()) {
                    return null;
                }
                if ($record->status !== 'expired') {
                    $record->update(['status' => 'expired']);
                }
                return $record;
            });

            if ($expired) {
                Storage::disk('local')->deleteDirectory("release-staging/{$expired->upload_uuid}");
                $expired->chunks()->delete();
                $pruned++;
            }
        }

        return $pruned;
    }

    public function abort(string $uuid, User $user): void
    {
        $upload = DB::transaction(function () use ($uuid, $user): ReleaseUpload {
            $record = ReleaseUpload::query()
                ->where('upload_uuid', $uuid)
                ->where('uploaded_by', $user->id)
                ->lockForUpdate()
                ->firstOrFail();
            if (! in_array($record->status, ['uploading', 'rejected', 'expired'], true)) {
                throw new InvalidArgumentException('Only unfinished or rejected release uploads can be aborted.');
            }
            $record->update(['status' => 'aborted']);
            return $record;
        });
        Storage::disk('local')->deleteDirectory("release-staging/{$upload->upload_uuid}");
        $upload->chunks()->delete();
    }

    private function assertUploadOpen(ReleaseUpload $upload): void
    {
        if ($upload->status !== 'uploading') {
            throw new InvalidArgumentException('Release upload is not accepting chunks.');
        }
        if ($upload->expires_at->isPast()) {
            $upload->update(['status' => 'expired']);
            throw new InvalidArgumentException('Release upload session has expired.');
        }
    }

    private function markRejected(ReleaseUpload $upload, string $archivePath): void
    {
        ReleaseUpload::query()->whereKey($upload->id)->where('status', 'assembling')->update(['status' => 'rejected']);
        Storage::disk('local')->delete($archivePath);
        Storage::disk('local')->deleteDirectory("release-staging/{$upload->upload_uuid}/chunks");
    }

    private function safeDisplayName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $name) ?: 'release.zip';
        return mb_substr($name, 0, 255);
    }
}
