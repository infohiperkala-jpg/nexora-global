<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\ReleaseUpdatePlan;
use App\Services\Releases\ReleaseArchiveInspector;
use App\Services\Releases\ReleaseArchiveExtractor;
use App\Services\Releases\ReleaseChunkUploadService;
use App\Services\Releases\ReleaseChangePreviewService;
use App\Services\Releases\ReleaseUpdatePlanService;
use App\Services\Releases\ReleaseBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ReleaseChunkUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'release.upload.max_total_bytes' => 1024 * 1024,
            'release.upload.max_chunk_bytes' => 1024,
            'release.upload.max_chunks' => 1024,
            'release.upload.ttl_minutes' => 60,
        ]);
    }

    public function test_version_update_page_renders_resumable_upload_urls(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        Auth::login($user);

        $html = view('admin.version-updates.index', [
            'version' => '1.0.0',
            'phpVersion' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'uploadLimit' => ['raw' => '2M', 'bytes' => 2097152],
            'postLimit' => ['raw' => '8M', 'bytes' => 8388608],
            'memoryLimit' => '128M',
            'maxExecutionTime' => '30',
            'maxInputTime' => '60',
            'freeDisk' => '1 GB',
            'totalDisk' => '2 GB',
            'storageWritable' => true,
            'extensions' => ['fileinfo' => true, 'json' => true, 'openssl' => true, 'pdo' => true, 'zip' => true],
            'releaseUploadChunkBytes' => 1048576,
            'releaseUploadMaxBytes' => 2147483648,
            'releaseTrustKeyConfigured' => true,
        ])->render();

        self::assertStringContainsString('بارگذاری خصوصی و قابل ادامه بسته', $html);
        self::assertStringContainsString('/admin/version-updates/uploads/__UPLOAD__/chunks/__INDEX__', $html);
        self::assertStringContainsString('release-upload-start', $html);
        self::assertStringContainsString('release-extract', $html);
        self::assertStringContainsString('/extract', $html);
        self::assertStringContainsString('/preview', $html);
        self::assertStringContainsString('release-preview', $html);
        self::assertStringContainsString('release-backup', $html);
        self::assertStringContainsString('/plans/__PLAN__/backup', $html);
        self::assertStringContainsString('release-database-backup', $html);
        self::assertStringContainsString('/plans/__PLAN__/database-backup', $html);
        self::assertStringContainsString('/plans/__PLAN__/file-backup/download', $html);
        self::assertStringContainsString('/plans/__PLAN__/database-backup/download', $html);
        self::assertStringContainsString('release-file-backup-download', $html);
        self::assertStringContainsString('release-database-backup-download', $html);
    }

    public function test_release_upload_accepts_chunks_out_of_order_and_retries_identically(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        $service = app(ReleaseChunkUploadService::class);
        $content = 'abcdef';
        $upload = $service->start([
            'original_name' => '../../release.zip',
            'total_bytes' => 6,
            'chunk_bytes' => 3,
            'chunk_count' => 2,
            'sha256' => hash('sha256', $content),
        ], $user);

        $second = UploadedFile::fake()->createWithContent('part.bin', 'def');
        $first = UploadedFile::fake()->createWithContent('part.bin', 'abc');

        $service->receive($upload->upload_uuid, 1, $second, hash('sha256', 'def'));
        $service->receive($upload->upload_uuid, 0, $first, hash('sha256', 'abc'));
        $retry = $service->receive($upload->upload_uuid, 0, $first, hash('sha256', 'abc'));

        self::assertSame(2, $retry->received_chunks);
        self::assertSame(6, $retry->received_bytes);
        self::assertSame('release.zip', $upload->fresh()->original_name);
        Storage::disk('local')->assertExists("release-staging/{$upload->upload_uuid}/chunks/0.part");
    }

    public function test_conflicting_retry_and_wrong_chunk_size_are_rejected(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        $service = app(ReleaseChunkUploadService::class);
        $upload = $service->start([
            'original_name' => 'release.zip',
            'total_bytes' => 6,
            'chunk_bytes' => 3,
            'chunk_count' => 2,
            'sha256' => hash('sha256', 'abcdef'),
        ], $user);

        $badLength = UploadedFile::fake()->createWithContent('part.bin', 'ab');
        try {
            $service->receive($upload->upload_uuid, 0, $badLength, hash('sha256', 'ab'));
            self::fail('Expected chunk size rejection.');
        } catch (InvalidArgumentException) {
            self::assertDatabaseCount('release_upload_chunks', 0);
        }

        $first = UploadedFile::fake()->createWithContent('part.bin', 'abc');
        $service->receive($upload->upload_uuid, 0, $first, hash('sha256', 'abc'));
        $conflict = UploadedFile::fake()->createWithContent('part.bin', 'XYZ');
        $this->expectException(InvalidArgumentException::class);
        $service->receive($upload->upload_uuid, 0, $conflict, hash('sha256', 'XYZ'));
    }

    public function test_upload_cannot_be_completed_until_every_chunk_arrives(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        $service = app(ReleaseChunkUploadService::class);
        $upload = $service->start([
            'original_name' => 'release.zip',
            'total_bytes' => 6,
            'chunk_bytes' => 3,
            'chunk_count' => 2,
            'sha256' => hash('sha256', 'abcdef'),
        ], $user);

        $this->expectException(InvalidArgumentException::class);
        $service->complete($upload->upload_uuid, app(ReleaseArchiveInspector::class));
    }

    public function test_aborted_upload_deletes_private_chunks(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        $service = app(ReleaseChunkUploadService::class);
        $upload = $service->start([
            'original_name' => 'release.zip',
            'total_bytes' => 3,
            'chunk_bytes' => 3,
            'chunk_count' => 1,
            'sha256' => hash('sha256', 'abc'),
        ], $user);
        $chunk = UploadedFile::fake()->createWithContent('part.bin', 'abc');
        $service->receive($upload->upload_uuid, 0, $chunk, hash('sha256', 'abc'));

        $service->abort($upload->upload_uuid, $user);

        self::assertSame('aborted', $upload->fresh()->status);
        Storage::disk('local')->assertMissing("release-staging/{$upload->upload_uuid}/chunks/0.part");
    }


    public function test_chunked_upload_assembles_and_verifies_a_signed_zip_without_extracting(): void
    {
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required.');
        }

        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privateKey);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        config(['release.public_key' => $details['key']]);

        $source = '<?php return "signed";';
        $unsigned = [
            'schema_version' => 1,
            'product' => 'NEXORA GLOBAL',
            'release_id' => 'nexora-upload-test',
            'version' => '1.2.3',
            'released_at' => '2026-12-01T12:00:00Z',
            'minimum_php' => '8.3',
            'required_extensions' => ['json', 'openssl', 'zip'],
            'files' => [[
                'path' => 'app/ReleaseExample.php',
                'sha256' => hash('sha256', $source),
                'size' => strlen($source),
            ]],
        ];
        $canonical = json_encode($this->sortRecursively($unsigned), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        self::assertTrue(openssl_sign($canonical, $signature, openssl_pkey_get_private($privateKey), OPENSSL_ALGO_SHA256));
        $manifest = $unsigned;
        $manifest['signature'] = ['algorithm' => 'RSA-SHA256', 'value' => base64_encode($signature)];

        $path = tempnam(sys_get_temp_dir(), 'nexora-signed-upload-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $zip->addFromString('app/ReleaseExample.php', $source);
        $zip->close();
        $archiveBytes = file_get_contents($path);
        unlink($path);
        self::assertIsString($archiveBytes);

        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        $service = app(ReleaseChunkUploadService::class);
        $upload = $service->start([
            'original_name' => 'signed-release.zip',
            'total_bytes' => strlen($archiveBytes),
            'chunk_bytes' => max(1, strlen($archiveBytes)),
            'chunk_count' => 1,
            'sha256' => hash('sha256', $archiveBytes),
        ], $user);
        $chunk = UploadedFile::fake()->createWithContent('chunk.part', $archiveBytes);
        $service->receive($upload->upload_uuid, 0, $chunk, hash('sha256', $archiveBytes));

        $verified = $service->complete($upload->upload_uuid, app(ReleaseArchiveInspector::class));

        self::assertSame('verified', $verified->status);
        self::assertSame('1.2.3', $verified->verified_manifest['version']);
        Storage::disk('local')->assertExists($verified->archive_path);
        Storage::disk('local')->assertMissing("release-staging/{$upload->upload_uuid}/chunks/0.part");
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

    public function test_expired_upload_sessions_are_pruned_and_private_chunks_deleted(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        $service = app(ReleaseChunkUploadService::class);
        $upload = $service->start([
            'original_name' => 'release.zip',
            'total_bytes' => 3,
            'chunk_bytes' => 3,
            'chunk_count' => 1,
            'sha256' => hash('sha256', 'abc'),
        ], $user);
        $chunk = UploadedFile::fake()->createWithContent('part.bin', 'abc');
        $service->receive($upload->upload_uuid, 0, $chunk, hash('sha256', 'abc'));

        $this->travel(61)->minutes();
        self::assertSame(1, $service->pruneExpired());
        self::assertSame('expired', $upload->fresh()->status);
        self::assertDatabaseCount('release_upload_chunks', 0);
        Storage::disk('local')->assertMissing("release-staging/{$upload->upload_uuid}/chunks/0.part");
    }

    public function test_upload_rejects_declared_chunk_count_mismatch(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tester@example.test', 'password' => 'test-password']);
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip',
            'total_bytes' => 6,
            'chunk_bytes' => 3,
            'chunk_count' => 1,
            'sha256' => hash('sha256', 'abcdef'),
        ], $user);
    }

    public function test_interrupted_assembly_recovers_a_complete_signed_archive(): void
    {
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required.');
        }

        $bytes = $this->makeSignedArchiveBytes();
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-recovery@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip', 'total_bytes' => strlen($bytes),
            'chunk_bytes' => 1024, 'chunk_count' => (int) ceil(strlen($bytes) / 1024), 'sha256' => hash('sha256', $bytes),
        ], $user);
        $archivePath = "release-staging/{$upload->upload_uuid}/package.zip";
        Storage::disk('local')->put($archivePath, $bytes);
        $upload->update(['status' => 'assembling']);
        $this->travel(20)->minutes();

        $result = app(ReleaseChunkUploadService::class)->recoverInterruptedAssemblies(app(ReleaseArchiveInspector::class));

        self::assertSame(['recovered' => 1, 'rejected' => 0, 'skipped' => 0], $result);
        self::assertSame('verified', $upload->fresh()->status);
        self::assertSame('1.2.3', $upload->fresh()->verified_manifest['version']);
        Storage::disk('local')->assertExists($archivePath);
    }

    public function test_interrupted_assembly_rejects_truncated_archive(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-reject@example.test', 'password' => 'test-password']);
        $bytes = 'truncated archive';
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip', 'total_bytes' => strlen($bytes),
            'chunk_bytes' => 1024, 'chunk_count' => (int) ceil(strlen($bytes) / 1024), 'sha256' => hash('sha256', $bytes),
        ], $user);
        $archivePath = "release-staging/{$upload->upload_uuid}/package.zip";
        Storage::disk('local')->put($archivePath, $bytes);
        $upload->update(['status' => 'assembling']);
        $this->travel(20)->minutes();

        $result = app(ReleaseChunkUploadService::class)->recoverInterruptedAssemblies(app(ReleaseArchiveInspector::class));

        self::assertSame(['recovered' => 0, 'rejected' => 1, 'skipped' => 0], $result);
        self::assertSame('rejected', $upload->fresh()->status);
        Storage::disk('local')->assertMissing($archivePath);
    }

    public function test_recovery_skips_an_assembly_with_an_active_file_lock(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-lock@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip', 'total_bytes' => 3, 'chunk_bytes' => 3,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abc'),
        ], $user);
        $directory = "release-staging/{$upload->upload_uuid}";
        Storage::disk('local')->makeDirectory($directory);
        $handle = fopen(Storage::disk('local')->path("{$directory}/assembly.lock"), 'c+b');
        self::assertIsResource($handle);
        self::assertTrue(flock($handle, LOCK_EX));
        $upload->update(['status' => 'assembling']);
        $this->travel(20)->minutes();

        try {
            $result = app(ReleaseChunkUploadService::class)->recoverInterruptedAssemblies(app(ReleaseArchiveInspector::class));
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        self::assertSame(['recovered' => 0, 'rejected' => 0, 'skipped' => 1], $result);
        self::assertSame('assembling', $upload->fresh()->status);
    }

    private function makeSignedArchiveBytes(string $relative = 'app/ReleaseExample.php', ?string $source = null, array $deletions = []): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $privateKey);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        config(['release.public_key' => $details['key']]);
        $source ??= '<?php return "signed";';
        $unsigned = [
            'schema_version' => 1, 'product' => 'NEXORA GLOBAL', 'release_id' => 'nexora-recovery-test',
            'version' => '1.2.3', 'released_at' => '2026-12-01T12:00:00Z', 'minimum_php' => '8.3',
            'required_extensions' => ['json', 'openssl', 'zip'],
            'files' => [['path' => $relative, 'sha256' => hash('sha256', $source), 'size' => strlen($source)]],
        ];
        if ($deletions !== []) {
            $unsigned['deletions'] = $deletions;
        }
        $canonical = json_encode($this->sortRecursively($unsigned), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        self::assertTrue(openssl_sign($canonical, $signature, openssl_pkey_get_private($privateKey), OPENSSL_ALGO_SHA256));
        $manifest = $unsigned;
        $manifest['signature'] = ['algorithm' => 'RSA-SHA256', 'value' => base64_encode($signature)];
        $path = tempnam(sys_get_temp_dir(), 'nexora-recovery-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $zip->addFromString($relative, $source);
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);
        self::assertIsString($bytes);
        return $bytes;
    }



    public function test_verified_release_extracts_only_to_private_staging(): void
    {
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required.');
        }

        $bytes = $this->makeSignedArchiveBytes();
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-extract@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip', 'total_bytes' => strlen($bytes),
            'chunk_bytes' => strlen($bytes), 'chunk_count' => 1, 'sha256' => hash('sha256', $bytes),
        ], $user);
        $archivePath = "release-staging/{$upload->upload_uuid}/package.zip";
        Storage::disk('local')->put($archivePath, $bytes);
        $manifest = app(ReleaseArchiveInspector::class)->inspect(Storage::disk('local')->path($archivePath));
        $upload->update(['status' => 'verified', 'archive_path' => $archivePath, 'verified_manifest' => $manifest, 'verified_at' => now()]);

        $extracted = app(ReleaseArchiveExtractor::class)->extract($upload->upload_uuid);

        self::assertSame("release-staging/{$upload->upload_uuid}/extracted", $extracted->extraction_path);
        self::assertNotNull($extracted->extracted_at);
        $file = "release-staging/{$upload->upload_uuid}/extracted/app/ReleaseExample.php";
        Storage::disk('local')->assertExists($file);
        self::assertSame('<?php return "signed";', Storage::disk('local')->get($file));
        self::assertSame('verified', $extracted->status);
        self::assertSame($extracted->extraction_path, app(ReleaseArchiveExtractor::class)->extract($upload->upload_uuid)->extraction_path);
        Storage::disk('local')->put($file, 'tampered private staged file');
        $this->expectException(RuntimeException::class);
        app(ReleaseArchiveExtractor::class)->extract($upload->upload_uuid);
    }

    public function test_extraction_rejects_an_archive_changed_after_verification(): void
    {
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required.');
        }

        $bytes = $this->makeSignedArchiveBytes();
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-tamper@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip', 'total_bytes' => strlen($bytes),
            'chunk_bytes' => strlen($bytes), 'chunk_count' => 1, 'sha256' => hash('sha256', $bytes),
        ], $user);
        $archivePath = "release-staging/{$upload->upload_uuid}/package.zip";
        Storage::disk('local')->put($archivePath, $bytes);
        $manifest = app(ReleaseArchiveInspector::class)->inspect(Storage::disk('local')->path($archivePath));
        $upload->update(['status' => 'verified', 'archive_path' => $archivePath, 'verified_manifest' => $manifest, 'verified_at' => now()]);
        Storage::disk('local')->put($archivePath, 'tampered');

        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveExtractor::class)->extract($upload->upload_uuid);
    }

    public function test_unverified_release_cannot_be_extracted(): void
    {
        $user = User::query()->create(['name' => 'Release Tester', 'email' => 'release-unverified@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip', 'total_bytes' => 3,
            'chunk_bytes' => 3, 'chunk_count' => 1, 'sha256' => hash('sha256', 'abc'),
        ], $user);

        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveExtractor::class)->extract($upload->upload_uuid);
    }



    public function test_change_preview_classifies_existing_file_without_modifying_live_application(): void
    {
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required.');
        }

        $relative = 'app/Models/ReleaseUpload.php';
        $livePath = base_path($relative);
        $original = file_get_contents($livePath);
        self::assertIsString($original);
        $bytes = $this->makeSignedArchiveBytes($relative, $original."\n// signed preview fixture\n");
        $user = User::query()->create(['name' => 'Release Preview', 'email' => 'release-preview@example.test', 'password' => 'test-password']);
        $service = app(ReleaseChunkUploadService::class);
        $upload = $service->start([
            'original_name' => 'preview.zip', 'total_bytes' => strlen($bytes),
            'chunk_bytes' => 1024, 'chunk_count' => (int) ceil(strlen($bytes) / 1024), 'sha256' => hash('sha256', $bytes),
        ], $user);
        $archivePath = 'release-staging/'.$upload->upload_uuid.'/package.zip';
        Storage::disk('local')->put($archivePath, $bytes);
        $manifest = app(ReleaseArchiveInspector::class)->inspect(Storage::disk('local')->path($archivePath));
        $upload->update(['status' => 'verified', 'archive_path' => $archivePath, 'verified_manifest' => $manifest, 'verified_at' => now()]);
        $extracted = app(ReleaseArchiveExtractor::class)->extract($upload->upload_uuid);

        $preview = app(ReleaseChangePreviewService::class)->preview($upload->upload_uuid);

        self::assertSame('replace', $preview['changes'][0]['action']);
        self::assertTrue($preview['read_only']);
        self::assertFalse($preview['applied']);
        self::assertSame($original, file_get_contents($livePath));
        self::assertSame([], $preview['deletions'], 'Files omitted from a signed release are never inferred as deletions.');
        self::assertSame($extracted->extraction_path, $upload->fresh()->extraction_path);
        Storage::disk('local')->put($extracted->extraction_path.'/unexpected.txt', 'not in signed inventory');
        $this->expectException(RuntimeException::class);
        app(ReleaseChangePreviewService::class)->preview($upload->upload_uuid);
    }



    public function test_change_preview_includes_only_explicitly_signed_deletions_without_deleting_live_files(): void
    {
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required.');
        }

        $relative = 'app/Models/ReleaseUpload.php';
        $livePath = base_path($relative);
        $original = file_get_contents($livePath);
        self::assertIsString($original);
        $bytes = $this->makeSignedArchiveBytes('app/ReleaseExample.php', '<?php return "signed";', [$relative]);
        $user = User::query()->create(['name' => 'Release Deletion Preview', 'email' => 'release-delete-preview@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'preview-deletion.zip', 'total_bytes' => strlen($bytes),
            'chunk_bytes' => 1024, 'chunk_count' => (int) ceil(strlen($bytes) / 1024), 'sha256' => hash('sha256', $bytes),
        ], $user);
        $archivePath = 'release-staging/'.$upload->upload_uuid.'/package.zip';
        Storage::disk('local')->put($archivePath, $bytes);
        $manifest = app(ReleaseArchiveInspector::class)->inspect(Storage::disk('local')->path($archivePath));
        $upload->update(['status' => 'verified', 'archive_path' => $archivePath, 'verified_manifest' => $manifest, 'verified_at' => now()]);
        app(ReleaseArchiveExtractor::class)->extract($upload->upload_uuid);

        $preview = app(ReleaseChangePreviewService::class)->preview($upload->upload_uuid);

        self::assertSame(1, $preview['summary']['delete']);
        self::assertSame(0, $preview['summary']['delete_missing']);
        self::assertSame($relative, $preview['deletions'][0]['path']);
        self::assertSame('delete', $preview['deletions'][0]['action']);
        self::assertSame($original, file_get_contents($livePath), 'A read-only preview must never delete a live file.');
    }



    public function test_release_plan_persists_immutable_preview_and_revalidates_to_ready(): void
    {
        $user = User::query()->create(['name' => 'Plan Owner', 'email' => 'plan-owner@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'plan.zip', 'total_bytes' => 6, 'chunk_bytes' => 6,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abcdef'),
        ], $user);
        $upload->update(['status' => 'verified', 'verified_manifest' => ['release_id' => 'nexora-plan-test', 'version' => '1.2.3', 'files' => []]]);
        $preview = [
            'upload_id' => $upload->upload_uuid, 'release_id' => 'nexora-plan-test', 'version' => '1.2.3',
            'summary' => ['operations' => 1, 'add' => 1, 'replace' => 0, 'delete' => 0],
            'changes' => [['path' => 'app/NewFile.php', 'action' => 'add', 'current_sha256' => null]],
            'deletions' => [],
            'pagination' => ['page' => 1, 'per_page' => 10000, 'total' => 1, 'last_page' => 1],
        ];
        $mock = \Mockery::mock(ReleaseChangePreviewService::class);
        $mock->shouldReceive('preview')->twice()->with($upload->upload_uuid, 1, 10000)->andReturn($preview, $preview);
        $this->app->instance(ReleaseChangePreviewService::class, $mock);

        $service = app(ReleaseUpdatePlanService::class);
        $plan = $service->create($upload->upload_uuid, $user);
        self::assertSame('prepared', $plan->status);
        self::assertSame($preview['changes'], $plan->preview['changes']);
        self::assertSame($preview['summary'], $plan->summary);
        self::assertDatabaseHas('release_update_plans', ['plan_uuid' => $plan->plan_uuid, 'status' => 'prepared']);

        $ready = $service->revalidate($plan->plan_uuid, $user);
        self::assertSame('ready', $ready->status);
        self::assertNotNull($ready->validated_at);
        self::assertSame($plan->preview_sha256, $ready->preview_sha256);
    }

    public function test_release_plan_becomes_stale_when_live_change_preview_changes(): void
    {
        $user = User::query()->create(['name' => 'Stale Plan Owner', 'email' => 'stale-plan-owner@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'stale-plan.zip', 'total_bytes' => 6, 'chunk_bytes' => 6,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abcdef'),
        ], $user);
        $upload->update(['status' => 'verified', 'verified_manifest' => ['release_id' => 'nexora-stale-plan', 'version' => '1.2.3', 'files' => []]]);
        $preview = [
            'upload_id' => $upload->upload_uuid, 'release_id' => 'nexora-stale-plan', 'version' => '1.2.3',
            'summary' => ['operations' => 1, 'add' => 1],
            'changes' => [['path' => 'app/NewFile.php', 'action' => 'add', 'current_sha256' => null]],
            'deletions' => [],
            'pagination' => ['page' => 1, 'per_page' => 10000, 'total' => 1, 'last_page' => 1],
        ];
        $changed = $preview;
        $changed['changes'][0]['action'] = 'replace';
        $changed['changes'][0]['current_sha256'] = str_repeat('a', 64);
        $mock = \Mockery::mock(ReleaseChangePreviewService::class);
        $mock->shouldReceive('preview')->twice()->with($upload->upload_uuid, 1, 10000)->andReturn($preview, $changed);
        $this->app->instance(ReleaseChangePreviewService::class, $mock);

        $service = app(ReleaseUpdatePlanService::class);
        $plan = $service->create($upload->upload_uuid, $user);
        $stale = $service->revalidate($plan->plan_uuid, $user);
        self::assertSame('stale', $stale->status);
        self::assertNotNull($stale->stale_at);
        self::assertNull($stale->validated_at);
    }

    public function test_release_plan_expires_when_its_ttl_has_elapsed(): void
    {
        $user = User::query()->create(['name' => 'Expired Plan Owner', 'email' => 'expired-plan-owner@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'expired-plan.zip', 'total_bytes' => 6, 'chunk_bytes' => 6,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abcdef'),
        ], $user);
        $upload->update(['status' => 'verified', 'verified_manifest' => ['release_id' => 'nexora-expired-plan', 'version' => '1.2.3', 'files' => []]]);
        $preview = [
            'upload_id' => $upload->upload_uuid, 'release_id' => 'nexora-expired-plan', 'version' => '1.2.3',
            'summary' => ['operations' => 0], 'changes' => [], 'deletions' => [],
            'pagination' => ['page' => 1, 'per_page' => 10000, 'total' => 0, 'last_page' => 1],
        ];
        $mock = \Mockery::mock(ReleaseChangePreviewService::class);
        $mock->shouldReceive('preview')->once()->with($upload->upload_uuid, 1, 10000)->andReturn($preview);
        $this->app->instance(ReleaseChangePreviewService::class, $mock);

        $plan = app(ReleaseUpdatePlanService::class)->create($upload->upload_uuid, $user);
        $plan->update(['expires_at' => now()->subMinute()]);
        $expired = app(ReleaseUpdatePlanService::class)->revalidate($plan->plan_uuid, $user);
        self::assertSame('expired', $expired->status);
        self::assertDatabaseHas('release_update_plans', ['plan_uuid' => $plan->plan_uuid, 'status' => 'expired']);
    }



    public function test_ready_plan_creates_a_private_verified_backup_of_replaced_and_deleted_files(): void
    {
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required.');
        }

        $user = User::query()->create(['name' => 'Backup Owner', 'email' => 'backup-owner@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'backup-plan.zip', 'total_bytes' => 6, 'chunk_bytes' => 6,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abcdef'),
        ], $user);
        $replacePath = 'app/Models/ReleaseUpload.php';
        $deletePath = 'app/Models/ReleaseUploadChunk.php';
        $replaceContent = file_get_contents(base_path($replacePath));
        $deleteContent = file_get_contents(base_path($deletePath));
        self::assertIsString($replaceContent);
        self::assertIsString($deleteContent);

        $plan = ReleaseUpdatePlan::query()->create([
            'plan_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'release_upload_id' => $upload->id,
            'created_by' => $user->id,
            'status' => 'ready',
            'release_id' => 'nexora-backup-test',
            'release_version' => '1.2.3',
            'manifest_sha256' => str_repeat('a', 64),
            'preview_sha256' => str_repeat('b', 64),
            'summary' => ['replace' => 1, 'delete' => 1],
            'preview' => [
                'changes' => [
                    ['path' => $replacePath, 'action' => 'replace', 'current_size' => strlen($replaceContent), 'current_sha256' => hash('sha256', $replaceContent)],
                    ['path' => $deletePath, 'action' => 'delete', 'current_size' => strlen($deleteContent), 'current_sha256' => hash('sha256', $deleteContent)],
                    ['path' => 'app/NewFile.php', 'action' => 'add', 'current_size' => null, 'current_sha256' => null],
                ],
            ],
            'expires_at' => now()->addMinutes(30),
        ]);

        $backup = app(ReleaseBackupService::class)->create($plan->plan_uuid, $user);

        self::assertSame('verified', $backup->status);
        self::assertSame(2, $backup->file_count);
        self::assertSame('backed_up', $plan->fresh()->status);
        self::assertSame(hash('sha256', $replaceContent), hash_file('sha256', base_path($replacePath)));
        self::assertSame(hash('sha256', $deleteContent), hash_file('sha256', base_path($deletePath)));
        Storage::disk('local')->assertExists($backup->storage_path);
        self::assertSame($backup->archive_sha256, hash_file('sha256', Storage::disk('local')->path($backup->storage_path)));

        $zip = new ZipArchive();
        self::assertTrue($zip->open(Storage::disk('local')->path($backup->storage_path)) === true);
        self::assertSame($replaceContent, $zip->getFromName('files/'.$replacePath));
        self::assertSame($deleteContent, $zip->getFromName('files/'.$deletePath));
        self::assertIsString($zip->getFromName('backup-manifest.json'));
        $zip->close();

        $retried = app(ReleaseBackupService::class)->create($plan->plan_uuid, $user);
        self::assertSame($backup->backup_uuid, $retried->backup_uuid);
        self::assertDatabaseCount('release_backups', 1);
    }

    public function test_backup_refuses_a_live_file_that_changed_after_preflight(): void
    {
        $user = User::query()->create(['name' => 'Stale Backup Owner', 'email' => 'stale-backup-owner@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'stale-backup.zip', 'total_bytes' => 6, 'chunk_bytes' => 6,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abcdef'),
        ], $user);
        $path = 'app/Models/ReleaseUpload.php';
        $content = file_get_contents(base_path($path));
        self::assertIsString($content);
        $plan = ReleaseUpdatePlan::query()->create([
            'plan_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'release_upload_id' => $upload->id,
            'created_by' => $user->id,
            'status' => 'ready',
            'release_id' => 'nexora-stale-backup',
            'release_version' => '1.2.3',
            'manifest_sha256' => str_repeat('a', 64),
            'preview_sha256' => str_repeat('b', 64),
            'summary' => ['replace' => 1],
            'preview' => ['changes' => [[
                'path' => $path, 'action' => 'replace',
                'current_size' => strlen($content), 'current_sha256' => str_repeat('0', 64),
            ]]],
            'expires_at' => now()->addMinutes(30),
        ]);

        try {
            app(ReleaseBackupService::class)->create($plan->plan_uuid, $user);
            self::fail('A changed live file must not be backed up as the approved preflight state.');
        } catch (RuntimeException) {
            self::assertSame('ready', $plan->fresh()->status);
            self::assertDatabaseCount('release_backups', 0);
        }
    }

    public function test_only_the_plan_creator_can_create_its_backup(): void
    {
        $owner = User::query()->create(['name' => 'Plan Owner', 'email' => 'backup-plan-owner@example.test', 'password' => 'test-password']);
        $other = User::query()->create(['name' => 'Other Admin', 'email' => 'backup-other-admin@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'owner-check.zip', 'total_bytes' => 6, 'chunk_bytes' => 6,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abcdef'),
        ], $owner);
        $plan = ReleaseUpdatePlan::query()->create([
            'plan_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'release_upload_id' => $upload->id,
            'created_by' => $owner->id,
            'status' => 'ready',
            'release_id' => 'nexora-owner-check',
            'release_version' => '1.2.3',
            'manifest_sha256' => str_repeat('a', 64),
            'preview_sha256' => str_repeat('b', 64),
            'summary' => [],
            'preview' => ['changes' => []],
            'expires_at' => now()->addMinutes(30),
        ]);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(ReleaseBackupService::class)->create($plan->plan_uuid, $other);
    }



    public function test_backup_refuses_when_a_planned_new_file_now_exists(): void
    {
        $user = User::query()->create(['name' => 'Changed Add Owner', 'email' => 'changed-add-owner@example.test', 'password' => 'test-password']);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'changed-add.zip', 'total_bytes' => 6, 'chunk_bytes' => 6,
            'chunk_count' => 1, 'sha256' => hash('sha256', 'abcdef'),
        ], $user);
        $path = 'app/Models/NexoraBackupAdd-'.\Illuminate\Support\Str::uuid().'.php';
        $absolute = base_path($path);
        $plan = ReleaseUpdatePlan::query()->create([
            'plan_uuid' => (string) \Illuminate\Support\Str::uuid(),
            'release_upload_id' => $upload->id,
            'created_by' => $user->id,
            'status' => 'ready',
            'release_id' => 'nexora-changed-add',
            'release_version' => '1.2.3',
            'manifest_sha256' => str_repeat('a', 64),
            'preview_sha256' => str_repeat('b', 64),
            'summary' => ['add' => 1],
            'preview' => ['changes' => [['path' => $path, 'action' => 'add', 'current_size' => null, 'current_sha256' => null]]],
            'expires_at' => now()->addMinutes(30),
        ]);
        file_put_contents($absolute, '<?php // appeared after preflight');

        try {
            app(ReleaseBackupService::class)->create($plan->plan_uuid, $user);
            self::fail('A planned new path that now exists must invalidate the backup attempt.');
        } catch (RuntimeException) {
            self::assertSame('ready', $plan->fresh()->status);
            self::assertDatabaseCount('release_backups', 0);
        } finally {
            @unlink($absolute);
        }
    }


}
