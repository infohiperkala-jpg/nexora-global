<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ReleaseBackup;
use App\Models\ReleaseDatabaseBackup;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use App\Services\Releases\ReleaseBackupDownloadService;
use App\Services\Releases\ReleaseChunkUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class ReleaseBackupDownloadTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private ReleaseUpdatePlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->owner = User::query()->create([
            'name' => 'Backup Download Owner',
            'email' => 'backup-download-'.Str::uuid().'@example.test',
            'password' => 'test-password',
        ]);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'download-test.zip',
            'total_bytes' => 1,
            'chunk_bytes' => 1,
            'chunk_count' => 1,
            'sha256' => hash('sha256', 'x'),
        ], $this->owner);

        $this->plan = ReleaseUpdatePlan::query()->create([
            'plan_uuid' => (string) Str::uuid(),
            'release_upload_id' => $upload->id,
            'created_by' => $this->owner->id,
            'status' => 'fully_backed_up',
            'release_id' => 'nexora-download-test',
            'release_version' => '1.2.3',
            'manifest_sha256' => str_repeat('a', 64),
            'preview_sha256' => str_repeat('b', 64),
            'summary' => [],
            'preview' => ['changes' => []],
            'expires_at' => now()->addMinutes(30),
        ]);
    }

    public function test_owner_can_download_a_file_backup_after_integrity_verification(): void
    {
        $uuid = (string) Str::uuid();
        $path = 'release-backups/'.$uuid.'.zip';
        $bytes = 'verified private file archive';
        Storage::disk('local')->put($path, $bytes);
        ReleaseBackup::query()->create([
            'backup_uuid' => $uuid,
            'release_update_plan_id' => $this->plan->id,
            'created_by' => $this->owner->id,
            'status' => 'verified',
            'storage_path' => $path,
            'archive_sha256' => hash('sha256', $bytes),
            'archive_bytes' => strlen($bytes),
            'file_count' => 1,
            'manifest' => ['files' => []],
            'verified_at' => now(),
        ]);

        $response = app(ReleaseBackupDownloadService::class)->fileBackup($this->plan->plan_uuid, $this->owner);

        self::assertSame(Storage::disk('local')->path($path), $response->getFile()->getPathname());
        self::assertStringContainsString('nexora-file-backup-'.$uuid.'.zip', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_owner_can_download_a_database_backup_after_integrity_verification(): void
    {
        $uuid = (string) Str::uuid();
        $path = 'release-database-backups/'.$uuid.'.sql.gz';
        $bytes = gzencode('SELECT 1;');
        self::assertIsString($bytes);
        Storage::disk('local')->put($path, $bytes);
        ReleaseDatabaseBackup::query()->create([
            'backup_uuid' => $uuid,
            'release_update_plan_id' => $this->plan->id,
            'created_by' => $this->owner->id,
            'status' => 'verified',
            'storage_path' => $path,
            'archive_sha256' => hash('sha256', $bytes),
            'content_sha256' => hash('sha256', 'SELECT 1;'),
            'archive_bytes' => strlen($bytes),
            'content_bytes' => strlen('SELECT 1;'),
            'table_count' => 1,
            'row_count' => 1,
            'manifest' => ['tables' => []],
            'verified_at' => now(),
        ]);

        $response = app(ReleaseBackupDownloadService::class)->databaseBackup($this->plan->plan_uuid, $this->owner);

        self::assertSame(Storage::disk('local')->path($path), $response->getFile()->getPathname());
        self::assertStringContainsString('nexora-database-backup-'.$uuid.'.sql.gz', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_download_rejects_a_backup_whose_archive_hash_has_changed(): void
    {
        $uuid = (string) Str::uuid();
        $path = 'release-backups/'.$uuid.'.zip';
        Storage::disk('local')->put($path, 'tampered bytes');
        ReleaseBackup::query()->create([
            'backup_uuid' => $uuid,
            'release_update_plan_id' => $this->plan->id,
            'created_by' => $this->owner->id,
            'status' => 'verified',
            'storage_path' => $path,
            'archive_sha256' => hash('sha256', 'original bytes'),
            'archive_bytes' => strlen('original bytes'),
            'file_count' => 1,
            'manifest' => ['files' => []],
            'verified_at' => now(),
        ]);

        $this->expectException(RuntimeException::class);
        app(ReleaseBackupDownloadService::class)->fileBackup($this->plan->plan_uuid, $this->owner);
    }

    public function test_another_user_cannot_download_a_backup_for_a_plan_they_do_not_own(): void
    {
        $other = User::query()->create([
            'name' => 'Different Admin',
            'email' => 'different-admin-'.Str::uuid().'@example.test',
            'password' => 'test-password',
        ]);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(ReleaseBackupDownloadService::class)->fileBackup($this->plan->plan_uuid, $other);
    }
}
