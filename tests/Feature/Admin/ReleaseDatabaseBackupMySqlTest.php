<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ReleaseBackup;
use App\Models\ReleaseBackupPairVerification;
use App\Models\ReleaseDatabaseBackup;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use App\Services\Releases\ReleaseChunkUploadService;
use App\Services\Releases\ReleaseBackupPairVerificationService;
use App\Services\Releases\ReleaseDatabaseBackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use ZipArchive;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase as BaseTestCase;

class ReleaseDatabaseBackupMySqlTest extends BaseTestCase
{
    private ?User $user = null;
    private ?string $uploadUuid = null;
    private ?string $planUuid = null;
    private ?string $fileBackupPath = null;
    private ?string $databaseBackupPath = null;
    private ?string $restoreDirectory = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('This integration test requires MySQL.');
        }
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        if (DB::connection()->getDriverName() === 'mysql' && $this->planUuid !== null) {
            $plan = ReleaseUpdatePlan::query()->where('plan_uuid', $this->planUuid)->first();
            if ($plan) {
                ReleaseBackupPairVerification::query()->where('release_update_plan_id', $plan->id)->delete();
                ReleaseDatabaseBackup::query()->where('release_update_plan_id', $plan->id)->delete();
                ReleaseBackup::query()->where('release_update_plan_id', $plan->id)->delete();
                $plan->delete();
            }
            if ($this->uploadUuid !== null) {
                \App\Models\ReleaseUpload::query()->where('upload_uuid', $this->uploadUuid)->delete();
            }
            if ($this->user) {
                $this->user->delete();
            }
        }
        if ($this->fileBackupPath !== null) {
            Storage::disk('local')->delete($this->fileBackupPath);
        }
        if ($this->databaseBackupPath !== null) {
            Storage::disk('local')->delete($this->databaseBackupPath);
        }
        if ($this->restoreDirectory !== null && is_dir($this->restoreDirectory)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->restoreDirectory, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($iterator as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($this->restoreDirectory);
        }
        parent::tearDown();
    }

    public function test_mysql_database_snapshot_streams_schema_and_rows_into_a_verified_private_gzip_file(): void
    {
        $this->user = User::query()->create([
            'name' => 'Database Backup Integration',
            'email' => 'db-backup-'.Str::uuid().'@example.test',
            'password' => 'test-password',
        ]);
        $upload = app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'mysql-snapshot-plan.zip',
            'total_bytes' => 1,
            'chunk_bytes' => 1,
            'chunk_count' => 1,
            'sha256' => hash('sha256', 'x'),
        ], $this->user);
        $this->uploadUuid = $upload->upload_uuid;

        $this->planUuid = (string) Str::uuid();
        $plan = ReleaseUpdatePlan::query()->create([
            'plan_uuid' => $this->planUuid,
            'release_upload_id' => $upload->id,
            'created_by' => $this->user->id,
            'status' => 'backed_up',
            'release_id' => 'nexora-mysql-backup-test',
            'release_version' => '1.2.3',
            'manifest_sha256' => str_repeat('a', 64),
            'preview_sha256' => str_repeat('b', 64),
            'summary' => [],
            'preview' => ['changes' => []],
            'expires_at' => now()->addMinutes(30),
        ]);

        // Build a real, manifest-bound file backup fixture. The test restores
        // it only into a disposable temporary directory after pair verification.
        $fileBackupUuid = (string) Str::uuid();
        $this->fileBackupPath = 'release-backups/'.$fileBackupUuid.'.zip';
        Storage::disk('local')->makeDirectory('release-backups');
        $fileBytes = "<?php return 'isolated restore rehearsal';";
        $fileManifest = [
            'schema_version' => 1,
            'product' => 'NEXORA GLOBAL FILE BACKUP',
            'backup_id' => $fileBackupUuid,
            'plan_id' => $plan->plan_uuid,
            'release_id' => $plan->release_id,
            'release_version' => $plan->release_version,
            'created_at' => now()->toIso8601String(),
            'files' => [[
                'path' => 'app/restore-fixture.php',
                'size' => strlen($fileBytes),
                'sha256' => hash('sha256', $fileBytes),
            ]],
        ];
        $zipPath = Storage::disk('local')->path($this->fileBackupPath);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        self::assertTrue($zip->addFromString('files/app/restore-fixture.php', $fileBytes));
        self::assertTrue($zip->addFromString('backup-manifest.json', $this->canonicalJson($fileManifest)));
        self::assertTrue($zip->close());
        $fileArchiveHash = hash_file('sha256', $zipPath);
        $fileArchiveBytes = filesize($zipPath);
        self::assertIsString($fileArchiveHash);
        self::assertIsInt($fileArchiveBytes);
        ReleaseBackup::query()->create([
            'backup_uuid' => $fileBackupUuid,
            'release_update_plan_id' => $plan->id,
            'created_by' => $this->user->id,
            'status' => 'verified',
            'storage_path' => $this->fileBackupPath,
            'archive_sha256' => $fileArchiveHash,
            'archive_bytes' => $fileArchiveBytes,
            'file_count' => 1,
            'manifest' => $fileManifest,
            'verified_at' => now(),
        ]);

        $backup = app(ReleaseDatabaseBackupService::class)->create($plan->plan_uuid, $this->user);
        $this->databaseBackupPath = $backup->storage_path;

        self::assertSame('verified', $backup->status);
        self::assertGreaterThan(0, $backup->table_count);
        self::assertGreaterThan(0, $backup->row_count);
        self::assertSame('fully_backed_up', $plan->fresh()->status);
        Storage::disk('local')->assertExists($backup->storage_path);

        // Verify that the exact file and database archives form one immutable pair.
        $pair = app(ReleaseBackupPairVerificationService::class)->verify($plan->plan_uuid, $this->user);
        self::assertSame($fileBackupUuid, ReleaseBackup::query()->findOrFail($pair->file_backup_id)->backup_uuid);
        self::assertSame($backup->backup_uuid, ReleaseDatabaseBackup::query()->findOrFail($pair->database_backup_id)->backup_uuid);
        self::assertSame($fileArchiveHash, $pair->file_archive_sha256);
        self::assertSame($backup->archive_sha256, $pair->database_archive_sha256);

        // Rehearse file restore only in a unique disposable directory.
        $this->restoreDirectory = sys_get_temp_dir().'/nexora-pair-restore-'.bin2hex(random_bytes(6));
        self::assertTrue(mkdir($this->restoreDirectory, 0700));
        $restoreZip = new ZipArchive();
        self::assertTrue($restoreZip->open(Storage::disk('local')->path($this->fileBackupPath)) === true);
        try {
            self::assertTrue($restoreZip->extractTo($this->restoreDirectory));
        } finally {
            $restoreZip->close();
        }
        $restoredFile = $this->restoreDirectory.'/files/app/restore-fixture.php';
        self::assertFileExists($restoredFile);
        self::assertSame(hash('sha256', $fileBytes), hash_file('sha256', $restoredFile));
        self::assertSame($backup->archive_sha256, hash_file('sha256', Storage::disk('local')->path($backup->storage_path)));

        $gzip = gzopen(Storage::disk('local')->path($backup->storage_path), 'rb');
        self::assertNotFalse($gzip);
        $content = '';
        while (! gzeof($gzip)) {
            $chunk = gzread($gzip, 1024 * 1024);
            self::assertNotFalse($chunk);
            $content .= $chunk;
        }
        gzclose($gzip);

        self::assertSame($backup->content_bytes, strlen($content));
        self::assertSame($backup->content_sha256, hash('sha256', $content));
        self::assertStringContainsString('CREATE TABLE '.chr(96).'users'.chr(96), $content);
        self::assertStringContainsString($this->user->email, $content);
        $this->assertLogicalDumpRestoresIntoAnEmptyDatabase($content, $backup->table_count, $this->user->email);
        self::assertSame($backup->backup_uuid, app(ReleaseDatabaseBackupService::class)->create($plan->plan_uuid, $this->user)->backup_uuid);
        self::assertDatabaseCount('release_database_backups', 1);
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

    private function assertLogicalDumpRestoresIntoAnEmptyDatabase(string $sql, int $expectedTables, string $email): void
    {
        $connection = config('database.connections.mysql');
        $database = 'nexora_restore_'.bin2hex(random_bytes(6));
        $admin = DB::connection()->getPdo();
        $admin->exec('CREATE DATABASE '.$this->quoteIdentifier($database).' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        try {
            $dsn = 'mysql:host='.$connection['host'].';port='.$connection['port'].';dbname='.$database.';charset=utf8mb4';
            $restore = new PDO($dsn, $connection['username'], $connection['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
            ]);
            $statement = $restore->query($sql);
            do {
                if ($statement->columnCount() > 0) {
                    $statement->fetchAll(PDO::FETCH_ASSOC);
                }
            } while ($statement->nextRowset());
            $statement->closeCursor();
            $tables = $restore->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            self::assertCount($expectedTables, $tables);
            $query = $restore->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
            $query->execute([$email]);
            self::assertSame(1, (int) $query->fetchColumn());
            $query->closeCursor();
        } finally {
            $admin->exec('DROP DATABASE '.$this->quoteIdentifier($database));
        }
    }

    private function quoteIdentifier(string $identifier): string
    {
        $tick = chr(96);
        return $tick.str_replace($tick, $tick.$tick, $identifier).$tick;
    }


}
