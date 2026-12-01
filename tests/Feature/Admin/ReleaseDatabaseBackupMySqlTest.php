<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ReleaseBackup;
use App\Models\ReleaseDatabaseBackup;
use App\Models\ReleaseUpdatePlan;
use App\Models\User;
use App\Services\Releases\ReleaseChunkUploadService;
use App\Services\Releases\ReleaseDatabaseBackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PDO;
use Tests\TestCase as BaseTestCase;

class ReleaseDatabaseBackupMySqlTest extends BaseTestCase
{
    private ?User $user = null;
    private ?string $uploadUuid = null;
    private ?string $planUuid = null;
    private ?string $fileBackupPath = null;
    private ?string $databaseBackupPath = null;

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

        $fileBackupUuid = (string) Str::uuid();
        $this->fileBackupPath = 'release-backups/'.$fileBackupUuid.'.zip';
        $fileBytes = 'verified-file-backup-fixture';
        Storage::disk('local')->put($this->fileBackupPath, $fileBytes);
        ReleaseBackup::query()->create([
            'backup_uuid' => $fileBackupUuid,
            'release_update_plan_id' => $plan->id,
            'created_by' => $this->user->id,
            'status' => 'verified',
            'storage_path' => $this->fileBackupPath,
            'archive_sha256' => hash('sha256', $fileBytes),
            'archive_bytes' => strlen($fileBytes),
            'file_count' => 0,
            'manifest' => ['files' => []],
            'verified_at' => now(),
        ]);

        $backup = app(ReleaseDatabaseBackupService::class)->create($plan->plan_uuid, $this->user);
        $this->databaseBackupPath = $backup->storage_path;

        self::assertSame('verified', $backup->status);
        self::assertGreaterThan(0, $backup->table_count);
        self::assertGreaterThan(0, $backup->row_count);
        self::assertSame('fully_backed_up', $plan->fresh()->status);
        Storage::disk('local')->assertExists($backup->storage_path);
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
