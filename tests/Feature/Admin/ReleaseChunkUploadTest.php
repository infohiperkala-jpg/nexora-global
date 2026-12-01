<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\ReleaseUpload;
use App\Models\User;
use App\Services\Releases\ReleaseArchiveInspector;
use App\Services\Releases\ReleaseChunkUploadService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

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

    public function test_release_upload_accepts_chunks_out_of_order_and_retries_identically(): void
    {
        $user = User::factory()->create();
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
        $user = User::factory()->create();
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
        $user = User::factory()->create();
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
        $user = User::factory()->create();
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

    public function test_upload_rejects_declared_chunk_count_mismatch(): void
    {
        $user = User::factory()->create();
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseChunkUploadService::class)->start([
            'original_name' => 'release.zip',
            'total_bytes' => 6,
            'chunk_bytes' => 3,
            'chunk_count' => 1,
            'sha256' => hash('sha256', 'abcdef'),
        ], $user);
    }
}
