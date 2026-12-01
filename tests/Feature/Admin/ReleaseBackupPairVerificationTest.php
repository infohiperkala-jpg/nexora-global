<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ReleaseBackup;
use App\Models\ReleaseDatabaseBackup;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use App\Services\Releases\ReleaseBackupPairVerificationService;
use App\Services\Releases\ReleaseChunkUploadService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class ReleaseBackupPairVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private ReleaseUpdatePlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::query()->create([
            'name' => 'Pair Verifier',
            'email' => 'pair-verifier-'.Str::uuid().'@example.test',
            'password' => 'test-password',
        ]);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'pair.zip',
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
            'release_id' => 'nexora-pair-test',
            'release_version' => '1.2.3',
            'manifest_sha256' => str_repeat('a', 64),
            'preview_sha256' => str_repeat('b', 64),
            'summary' => [],
            'preview' => ['changes' => []],
            'expires_at' => now()->addHour(),
        ]);
    }

    public function test_a_matching_pair_is_reverified_and_recorded_immutably(): void
    {
        if (! extension_loaded('zip') || ! function_exists('gzencode')) {
            $this->markTestSkipped('ZIP and zlib extensions are required.');
        }

        $fileUuid = (string) Str::uuid();
        $fileBytes = 'release file payload';
        $fileManifest = [
            'schema_version' => 1,
            'product' => 'NEXORA GLOBAL FILE BACKUP',
            'backup_id' => $fileUuid,
            'plan_id' => $this->plan->plan_uuid,
            'release_id' => $this->plan->release_id,
            'release_version' => $this->plan->release_version,
            'created_at' => now()->toIso8601String(),
            'files' => [[
                'path' => 'app/example.php',
                'size' => strlen($fileBytes),
                'sha256' => hash('sha256', $fileBytes),
            ]],
        ];
        $zipPath = Storage::disk('local')->path('release-backups/'.$fileUuid.'.zip');
        Storage::disk('local')->makeDirectory('release-backups');
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('files/app/example.php', $fileBytes);
        $zip->addFromString('backup-manifest.json', $this->canonicalJson($fileManifest));
        self::assertTrue($zip->close());
        $fileHash = hash_file('sha256', $zipPath);
        $fileSize = filesize($zipPath);
        self::assertIsString($fileHash);
        self::assertIsInt($fileSize);

        $fileBackup = ReleaseBackup::query()->create([
            'backup_uuid' => $fileUuid,
            'release_update_plan_id' => $this->plan->id,
            'created_by' => $this->owner->id,
            'status' => 'verified',
            'storage_path' => 'release-backups/'.$fileUuid.'.zip',
            'archive_sha256' => $fileHash,
            'archive_bytes' => $fileSize,
            'file_count' => 1,
            'manifest' => $fileManifest,
            'verified_at' => now(),
        ]);

        $sql = 'CREATE TABLE example (id INT);';
        $gzip = gzencode($sql);
        self::assertIsString($gzip);
        $dbUuid = (string) Str::uuid();
        Storage::disk('local')->put('release-database-backups/'.$dbUuid.'.sql.gz', $gzip);
        $dbHash = hash('sha256', $gzip);
        $dbManifest = [
            'schema_version' => 1,
            'product' => 'NEXORA GLOBAL MYSQL BACKUP',
            'backup_id' => $dbUuid,
            'plan_id' => $this->plan->plan_uuid,
            'release_id' => $this->plan->release_id,
            'release_version' => $this->plan->release_version,
            'database_name' => 'test',
            'server_version' => '8.0',
            'created_at' => now()->toIso8601String(),
            'tables' => [['name' => 'example', 'engine' => 'InnoDB', 'rows' => 0]],
            'table_count' => 1,
            'row_count' => 0,
            'content_bytes' => strlen($sql),
            'content_sha256' => hash('sha256', $sql),
            'archive_bytes' => strlen($gzip),
            'archive_sha256' => $dbHash,
            'file_backup_sha256' => $fileHash,
        ];
        $databaseBackup = ReleaseDatabaseBackup::query()->create([
            'backup_uuid' => $dbUuid,
            'release_update_plan_id' => $this->plan->id,
            'created_by' => $this->owner->id,
            'status' => 'verified',
            'storage_path' => 'release-database-backups/'.$dbUuid.'.sql.gz',
            'archive_sha256' => $dbHash,
            'content_sha256' => hash('sha256', $sql),
            'archive_bytes' => strlen($gzip),
            'content_bytes' => strlen($sql),
            'table_count' => 1,
            'row_count' => 0,
            'manifest' => $dbManifest,
            'verified_at' => now(),
        ]);

        $service = app(ReleaseBackupPairVerificationService::class);
        $record = $service->verify($this->plan->plan_uuid, $this->owner);
        self::assertSame($fileBackup->id, $record->file_backup_id);
        self::assertSame($databaseBackup->id, $record->database_backup_id);
        self::assertSame($fileHash, $record->file_archive_sha256);
        self::assertSame($dbHash, $record->database_archive_sha256);
        self::assertSame(1, \App\Models\ReleaseBackupPairVerification::query()->count());

        $again = $service->verify($this->plan->plan_uuid, $this->owner);
        self::assertSame($record->id, $again->id);
        self::assertSame(1, \App\Models\ReleaseBackupPairVerification::query()->count());

        // An existing "successful" record is immutable: altered snapshot
        // metadata must not be silently accepted by the idempotent path.
        $record->update(['verification_sha256' => str_repeat('0', 64)]);
        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A modified immutable verification digest must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('immutable verification', strtolower($exception->getMessage()));
        }
        $record->update(['verification_sha256' => hash('sha256', $this->canonicalJson([
            'schema_version' => 1,
            'plan_id' => $this->plan->plan_uuid,
            'release_id' => $this->plan->release_id,
            'release_version' => $this->plan->release_version,
            'file_backup_id' => $fileUuid,
            'file_archive_sha256' => $fileHash,
            'file_archive_bytes' => $fileSize,
            'database_backup_id' => $dbUuid,
            'database_archive_sha256' => $dbHash,
            'database_archive_bytes' => strlen($gzip),
            'database_content_sha256' => hash('sha256', $sql),
            'database_content_bytes' => strlen($sql),
        ]))]);

        // The verifier must stop bounded decompression before exceeding
        // the configured uncompressed database snapshot ceiling.
        $originalLimit = config('release.database_backup.max_total_bytes', 2147483648);
        config(['release.database_backup.max_total_bytes' => max(1, strlen($sql) - 1)]);
        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A GZIP stream exceeding the configured expanded-size limit must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('verification limit', strtolower($exception->getMessage()));
        } finally {
            config(['release.database_backup.max_total_bytes' => $originalLimit]);
        }

        // ZIP entries are streamed too: a valid archive hash must not
        // permit unbounded decompression of file backup contents.
        $originalFileLimit = config('release.backup.max_total_bytes', 2147483648);
        config(['release.backup.max_total_bytes' => strlen($fileBytes) - 1]);
        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A file backup exceeding its configured expanded-size limit must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('expanded-content verification limit', strtolower($exception->getMessage()));
        } finally {
            config(['release.backup.max_total_bytes' => $originalFileLimit]);
        }

        // The embedded JSON manifest is streamed and size-bounded before
        // its contents are hashed, avoiding an unbounded getFromName() read.
        $originalManifestLimit = config('release.backup.max_manifest_bytes', 16777216);
        config(['release.backup.max_manifest_bytes' => 1]);
        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('An oversized file backup manifest must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('manifest exceeds its configured verification limit', strtolower($exception->getMessage()));
        } finally {
            config(['release.backup.max_manifest_bytes' => $originalManifestLimit]);
        }

        // A truncated gzip trailer can be silently accepted by gzread(); the
        // verifier must require the streaming inflater's real end marker.
        $truncated = substr($gzip, 0, -1);
        self::assertNotSame($gzip, $truncated);
        $truncatedHash = hash('sha256', $truncated);
        Storage::disk('local')->put('release-database-backups/'.$dbUuid.'.sql.gz', $truncated);
        $databaseBackup->update([
            'archive_sha256' => $truncatedHash,
            'archive_bytes' => strlen($truncated),
            'manifest' => array_merge($dbManifest, [
                'archive_sha256' => $truncatedHash,
                'archive_bytes' => strlen($truncated),
            ]),
        ]);

        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A truncated GZIP archive must never be accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('GZIP', $exception->getMessage());
        }

        // Valid compressed content followed by unconsumed bytes is not a valid backup archive.
        $trailing = $gzip.'NEXORA-TRAILING';
        $trailingHash = hash('sha256', $trailing);
        Storage::disk('local')->put('release-database-backups/'.$dbUuid.'.sql.gz', $trailing);
        $databaseBackup->update([
            'archive_sha256' => $trailingHash,
            'archive_bytes' => strlen($trailing),
            'manifest' => array_merge($dbManifest, [
                'archive_sha256' => $trailingHash,
                'archive_bytes' => strlen($trailing),
            ]),
        ]);
        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('Trailing bytes after a GZIP stream must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('GZIP', $exception->getMessage());
        }

        // Table inventory totals must agree with the database snapshot metadata.
        Storage::disk('local')->put('release-database-backups/'.$dbUuid.'.sql.gz', $gzip);
        $databaseBackup->update([
            'archive_sha256' => $dbHash,
            'archive_bytes' => strlen($gzip),
            'manifest' => array_merge($dbManifest, [
                'tables' => [['name' => 'example', 'engine' => 'InnoDB', 'rows' => 1]],
            ]),
        ]);
        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('Inconsistent table and row totals must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('manifest', strtolower($exception->getMessage()));
        }

        // A database manifest must reference this exact file-backup archive.
        $databaseBackup->update([
            'manifest' => array_merge($dbManifest, ['file_backup_sha256' => str_repeat('f', 64)]),
        ]);
        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A database manifest referencing a different file backup must be rejected.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('manifest', strtolower($exception->getMessage()));
        }

        // Recreate the matching manifest, then inject an unlisted ZIP entry.
        $databaseBackup->update(['manifest' => $dbManifest]);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath) === true);
        self::assertTrue($zip->addFromString('unexpected.txt', 'not in the signed inventory'));
        self::assertTrue($zip->close());
        $tamperedFileHash = hash_file('sha256', $zipPath);
        $tamperedFileSize = filesize($zipPath);
        self::assertIsString($tamperedFileHash);
        self::assertIsInt($tamperedFileSize);
        $fileBackup->update([
            'archive_sha256' => $tamperedFileHash,
            'archive_bytes' => $tamperedFileSize,
        ]);
        $databaseBackup->update([
            'manifest' => array_merge($dbManifest, ['file_backup_sha256' => $tamperedFileHash]),
        ]);

        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('An unlisted ZIP entry must never be accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('unexpected', strtolower($exception->getMessage()));
        }

        // A ZIP entry whose Unix mode is a symlink must be rejected even when
        // its name and bytes otherwise match the manifest inventory.
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        self::assertTrue($zip->addFromString('files/app/example.php', $fileBytes));
        self::assertTrue($zip->addFromString('backup-manifest.json', $this->canonicalJson($fileManifest)));
        self::assertTrue($zip->setExternalAttributesName(
            'files/app/example.php',
            ZipArchive::OPSYS_UNIX,
            0120777 << 16,
        ));
        self::assertTrue($zip->close());
        $symlinkZipHash = hash_file('sha256', $zipPath);
        $symlinkZipBytes = filesize($zipPath);
        self::assertIsString($symlinkZipHash);
        self::assertIsInt($symlinkZipBytes);
        $fileBackup->update([
            'archive_sha256' => $symlinkZipHash,
            'archive_bytes' => $symlinkZipBytes,
        ]);
        $databaseBackup->update([
            'manifest' => array_merge($dbManifest, ['file_backup_sha256' => $symlinkZipHash]),
        ]);

        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A ZIP symlink entry must never be accepted.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('symlink', strtolower($exception->getMessage()));
        }

        // Even a structurally valid archive must not smuggle protected paths.
        $protectedManifest = array_merge($fileManifest, [
            'files' => [[
                'path' => '.env.production',
                'size' => strlen($fileBytes),
                'sha256' => hash('sha256', $fileBytes),
            ]],
        ]);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        self::assertTrue($zip->addFromString('files/.env.production', $fileBytes));
        self::assertTrue($zip->addFromString('backup-manifest.json', $this->canonicalJson($protectedManifest)));
        self::assertTrue($zip->close());
        $protectedZipHash = hash_file('sha256', $zipPath);
        $protectedZipBytes = filesize($zipPath);
        self::assertIsString($protectedZipHash);
        self::assertIsInt($protectedZipBytes);
        $fileBackup->update([
            'archive_sha256' => $protectedZipHash,
            'archive_bytes' => $protectedZipBytes,
            'manifest' => $protectedManifest,
        ]);
        $databaseBackup->update([
            'manifest' => array_merge($dbManifest, ['file_backup_sha256' => $protectedZipHash]),
        ]);

        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A protected .env.production path must never be accepted in a file backup.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('protected path', strtolower($exception->getMessage()));
        }

        // Per-directory server configuration is unsafe even below public/.
        $nestedProtectedManifest = array_merge($fileManifest, [
            'files' => [[
                'path' => 'public/assets/.htaccess',
                'size' => strlen($fileBytes),
                'sha256' => hash('sha256', $fileBytes),
            ]],
        ]);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        self::assertTrue($zip->addFromString('files/public/assets/.htaccess', $fileBytes));
        self::assertTrue($zip->addFromString('backup-manifest.json', $this->canonicalJson($nestedProtectedManifest)));
        self::assertTrue($zip->close());
        $nestedProtectedHash = hash_file('sha256', $zipPath);
        $nestedProtectedBytes = filesize($zipPath);
        self::assertIsString($nestedProtectedHash);
        self::assertIsInt($nestedProtectedBytes);
        $fileBackup->update([
            'archive_sha256' => $nestedProtectedHash,
            'archive_bytes' => $nestedProtectedBytes,
            'manifest' => $nestedProtectedManifest,
        ]);
        $databaseBackup->update([
            'manifest' => array_merge($dbManifest, ['file_backup_sha256' => $nestedProtectedHash]),
        ]);

        try {
            $service->verify($this->plan->plan_uuid, $this->owner);
            self::fail('A nested Apache configuration file must never be accepted in a file backup.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('unsafe or protected path', strtolower($exception->getMessage()));
        }
    }

    public function test_verification_fails_closed_when_one_backup_is_missing(): void
    {
        $this->expectException(RuntimeException::class);
        app(ReleaseBackupPairVerificationService::class)->verify($this->plan->plan_uuid, $this->owner);
    }

    public function test_verification_is_scoped_to_the_plan_owner(): void
    {
        $other = User::query()->create([
            'name' => 'Different Administrator',
            'email' => 'different-admin-'.Str::uuid().'@example.test',
            'password' => 'test-password',
        ]);

        $this->expectException(ModelNotFoundException::class);
        app(ReleaseBackupPairVerificationService::class)->verify($this->plan->plan_uuid, $other);
    }

    public function test_expired_or_stale_plans_cannot_be_verified(): void
    {
        $this->plan->update(['expires_at' => now()->subMinute()]);
        try {
            app(ReleaseBackupPairVerificationService::class)->verify($this->plan->plan_uuid, $this->owner);
            self::fail('An expired plan must not be verified.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('current', $exception->getMessage());
        }

        $this->plan->update(['expires_at' => now()->addHour(), 'stale_at' => now()]);
        $this->expectException(RuntimeException::class);
        app(ReleaseBackupPairVerificationService::class)->verify($this->plan->plan_uuid, $this->owner);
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
