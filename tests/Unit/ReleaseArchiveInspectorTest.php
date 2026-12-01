<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Releases\ReleaseArchiveInspector;
use InvalidArgumentException;
use Tests\TestCase;
use ZipArchive;

class ReleaseArchiveInspectorTest extends TestCase
{
    private string $privateKey = '';
    private string $publicKey = '';
    private array $archives = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('zip')) {
            self::markTestSkipped('PHP ext-zip is required for archive inspection tests.');
        }
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $this->privateKey);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        $this->publicKey = $details['key'];
        config(['release.public_key' => $this->publicKey]);
    }

    protected function tearDown(): void
    {
        foreach ($this->archives as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_valid_archive_matches_signed_inventory_and_is_not_extracted(): void
    {
        $contents = '<?php return "safe";';
        $archive = $this->archive(['app/Example.php' => $contents]);
        $verified = app(ReleaseArchiveInspector::class)->inspect($archive);

        self::assertSame('1.2.3', $verified['version']);
        self::assertFileExists($archive);
        self::assertDirectoryDoesNotExist(dirname($archive).'/app');
    }

    public function test_tampered_file_is_rejected_by_streamed_sha256_check(): void
    {
        $archive = $this->archive(['app/Example.php' => '<?php return "tampered";'], ['app/Example.php' => '<?php return "Tampered";']);
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveInspector::class)->inspect($archive);
    }

    public function test_unlisted_archive_file_is_rejected(): void
    {
        $archive = $this->archive(['app/Example.php' => 'safe', 'app/Extra.php' => 'extra'], ['app/Example.php' => 'safe']);
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveInspector::class)->inspect($archive);
    }

    public function test_missing_inventory_file_is_rejected(): void
    {
        $archive = $this->archive([], ['app/Example.php' => 'required']);
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveInspector::class)->inspect($archive);
    }

    public function test_traversal_archive_entry_is_rejected(): void
    {
        $archive = $this->archive(['../escape.php' => 'bad'], ['app/Example.php' => 'safe']);
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveInspector::class)->inspect($archive);
    }

    public function test_case_colliding_extra_entry_is_rejected(): void
    {
        $archive = $this->archive(
            ['app/Example.php' => 'safe', 'app/example.php' => 'extra'],
            ['app/Example.php' => 'safe']
        );
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveInspector::class)->inspect($archive);
    }

    public function test_unix_symlink_entry_is_rejected(): void
    {
        $archive = $this->archive(['app/link' => 'target'], ['app/link' => 'target']);
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($archive));
        self::assertTrue($zip->setExternalAttributesName('app/link', ZipArchive::OPSYS_UNIX, 0120777 << 16));
        $zip->close();

        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveInspector::class)->inspect($archive);
    }

    public function test_high_compression_ratio_is_rejected(): void
    {
        $archive = $this->archive(['app/Example.php' => str_repeat('A', 100000)]);
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseArchiveInspector::class)->inspect($archive);
    }

    private function archive(array $actualFiles, ?array $signedFiles = null): string
    {
        $signedFiles ??= $actualFiles;
        $inventory = [];
        foreach ($signedFiles as $path => $contents) {
            $inventory[] = ['path' => $path, 'sha256' => hash('sha256', $contents), 'size' => strlen($contents)];
        }
        $manifest = $this->sign([
            'schema_version' => 1,
            'product' => 'NEXORA GLOBAL',
            'release_id' => 'nexora-test-001',
            'version' => '1.2.3',
            'released_at' => '2026-12-01T12:00:00Z',
            'minimum_php' => '8.3',
            'required_extensions' => ['json', 'openssl', 'zip'],
            'files' => $inventory,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'nexora-release-');
        self::assertNotFalse($path);
        $zip = new ZipArchive();
        self::assertSame(true, $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        if ($actualFiles === []) { $zip->addEmptyDir('app'); }
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        foreach ($actualFiles as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();
        $this->archives[] = $path;

        return $path;
    }

    private function sign(array $manifest): array
    {
        $payload = json_encode($this->sortRecursively($manifest), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $key = openssl_pkey_get_private($this->privateKey);
        self::assertNotFalse($key);
        self::assertTrue(openssl_sign($payload, $signature, $key, OPENSSL_ALGO_SHA256));
        $manifest['signature'] = ['algorithm' => 'RSA-SHA256', 'value' => base64_encode($signature)];

        return $manifest;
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
