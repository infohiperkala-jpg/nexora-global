<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReleaseUpload;
use App\Services\Releases\ReleaseArchiveInspector;
use App\Services\Releases\ReleaseChunkUploadService;
use App\Services\Releases\ReleaseArchiveExtractor;
use App\Services\Releases\ReleaseChangePreviewService;
use App\Services\Releases\ReleaseUpdatePlanService;
use App\Services\Releases\ReleaseBackupService;
use App\Services\Releases\ReleaseBackupDownloadService;
use App\Services\Releases\ReleaseDatabaseBackupService;
use App\Services\Releases\ReleaseBackupPairVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class ReleaseUploadController extends Controller
{
    public function start(Request $request, ReleaseChunkUploadService $service): JsonResponse
    {
        $data = $request->validate([
            'original_name' => ['required', 'string', 'max:255'],
            'total_bytes' => ['required', 'integer', 'min:1'],
            'chunk_bytes' => ['required', 'integer', 'min:1'],
            'chunk_count' => ['required', 'integer', 'min:1'],
            'sha256' => ['required', 'string', 'regex:/^[a-fA-F0-9]{64}$/'],
        ]);

        try {
            $upload = $service->start($data, $request->user());
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'upload_id' => $upload->upload_uuid,
            'status' => $upload->status,
            'chunk_count' => $upload->chunk_count,
            'chunk_bytes' => $upload->chunk_bytes,
            'expires_at' => $upload->expires_at->toIso8601String(),
        ], 201);
    }

    public function status(string $upload, Request $request): JsonResponse
    {
        $record = ReleaseUpload::query()->where('upload_uuid', $upload)->firstOrFail();
        abort_unless($record->uploaded_by === $request->user()->id, 403);
        return response()->json([
            'upload_id' => $record->upload_uuid,
            'status' => $record->status,
            'received_chunks' => $record->received_chunks,
            'chunk_count' => $record->chunk_count,
            'received_bytes' => $record->received_bytes,
            'total_bytes' => $record->total_bytes,
            'received_indices' => $record->chunks()->orderBy('chunk_index')->pluck('chunk_index')->all(),
            'expires_at' => $record->expires_at->toIso8601String(),
            'version' => $record->verified_manifest['version'] ?? null,
        ]);
    }

    public function chunk(string $upload, int $index, Request $request, ReleaseChunkUploadService $service): JsonResponse
    {
        $this->assertOwner($upload, $request);
        $data = $request->validate([
            'chunk' => ['required', 'file', 'max:'.(int) ceil(((int) config('release.upload.max_chunk_bytes', 1048576)) / 1024)],
            'sha256' => ['required', 'string', 'regex:/^[a-fA-F0-9]{64}$/'],
        ]);

        try {
            $record = $service->receive($upload, $index, $data['chunk'], $data['sha256']);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'upload_id' => $record->upload_uuid,
            'status' => $record->status,
            'received_chunks' => $record->received_chunks,
            'chunk_count' => $record->chunk_count,
            'received_bytes' => $record->received_bytes,
        ]);
    }

    public function complete(string $upload, Request $request, ReleaseChunkUploadService $service, ReleaseArchiveInspector $inspector): JsonResponse
    {
        $this->assertOwner($upload, $request);
        try {
            $record = $service->complete($upload, $inspector);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'upload_id' => $record->upload_uuid,
            'status' => $record->status,
            'version' => $record->verified_manifest['version'] ?? null,
            'release_id' => $record->verified_manifest['release_id'] ?? null,
            'verified_at' => $record->verified_at?->toIso8601String(),
        ]);
    }

    public function extract(string $upload, Request $request, ReleaseArchiveExtractor $extractor): JsonResponse
    {
        $this->assertOwner($upload, $request);

        try {
            $record = $extractor->extract($upload);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'upload_id' => $record->upload_uuid,
            'status' => $record->status,
            'version' => $record->verified_manifest['version'] ?? null,
            'extraction_path' => $record->extraction_path,
            'extracted_at' => $record->extracted_at?->toIso8601String(),
            'activated' => false,
        ]);
    }


    public function preview(string $upload, Request $request, ReleaseChangePreviewService $preview): JsonResponse
    {
        $this->assertOwner($upload, $request);

        try {
            $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);
            return response()->json($preview->preview($upload, (int) ($data['page'] ?? 1)));
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }
    }


    public function createPlan(string $upload, Request $request, ReleaseUpdatePlanService $plans): JsonResponse
    {
        $this->assertOwner($upload, $request);
        try {
            $plan = $plans->create($upload, $request->user());
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'plan_id' => $plan->plan_uuid,
            'status' => $plan->status,
            'release_id' => $plan->release_id,
            'version' => $plan->release_version,
            'summary' => $plan->summary,
            'expires_at' => $plan->expires_at->toIso8601String(),
            'validated_at' => null,
        ], 201);
    }

    public function downloadFileBackup(string $plan, Request $request, ReleaseBackupDownloadService $downloads)
    {
        try {
            return $downloads->fileBackup($plan, $request->user());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }
    }

    public function downloadDatabaseBackup(string $plan, Request $request, ReleaseBackupDownloadService $downloads)
    {
        try {
            return $downloads->databaseBackup($plan, $request->user());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }
    }

    public function verifyBackupPair(string $plan, Request $request, ReleaseBackupPairVerificationService $verifier): JsonResponse
    {
        try {
            $record = $verifier->verify($plan, $request->user());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'verification_id' => $record->verification_uuid,
            'status' => 'verified',
            'release_id' => $record->release_id,
            'version' => $record->release_version,
            'file_archive_sha256' => $record->file_archive_sha256,
            'database_archive_sha256' => $record->database_archive_sha256,
            'database_content_sha256' => $record->database_content_sha256,
            'verification_sha256' => $record->verification_sha256,
            'verified_at' => $record->verified_at->toIso8601String(),
            'live_files_changed' => false,
            'database_restored' => false,
        ]);
    }

    public function createDatabaseBackup(string $plan, Request $request, ReleaseDatabaseBackupService $backups): JsonResponse
    {
        try {
            $backup = $backups->create($plan, $request->user());
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'backup_id' => $backup->backup_uuid,
            'status' => $backup->status,
            'table_count' => $backup->table_count,
            'row_count' => $backup->row_count,
            'archive_bytes' => $backup->archive_bytes,
            'archive_sha256' => $backup->archive_sha256,
            'content_sha256' => $backup->content_sha256,
            'verified_at' => $backup->verified_at->toIso8601String(),
            'database_included' => true,
            'live_files_changed' => false,
        ], 201);
    }

    public function createBackup(string $plan, Request $request, ReleaseBackupService $backups): JsonResponse
    {
        try {
            $backup = $backups->create($plan, $request->user());
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'backup_id' => $backup->backup_uuid,
            'status' => $backup->status,
            'file_count' => $backup->file_count,
            'archive_bytes' => $backup->archive_bytes,
            'archive_sha256' => $backup->archive_sha256,
            'verified_at' => $backup->verified_at->toIso8601String(),
            'live_files_changed' => false,
            'database_included' => false,
        ], 201);
    }

    public function revalidatePlan(string $plan, Request $request, ReleaseUpdatePlanService $plans): JsonResponse
    {
        try {
            $record = $plans->revalidate($plan, $request->user());
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'plan_id' => $record->plan_uuid,
            'status' => $record->status,
            'release_id' => $record->release_id,
            'version' => $record->release_version,
            'summary' => $record->summary,
            'expires_at' => $record->expires_at->toIso8601String(),
            'validated_at' => $record->validated_at?->toIso8601String(),
        ]);
    }

    public function abort(string $upload, Request $request, ReleaseChunkUploadService $service): JsonResponse
    {
        try {
            $service->abort($upload, $request->user());
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['status' => 'aborted']);
    }

    private function assertOwner(string $uuid, Request $request): void
    {
        $record = ReleaseUpload::query()->where('upload_uuid', $uuid)->firstOrFail();
        abort_unless($record->uploaded_by === $request->user()->id, 403);
    }
}
