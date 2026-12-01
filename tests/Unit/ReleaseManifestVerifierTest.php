<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Releases\ReleaseManifestVerifier;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class ReleaseManifestVerifierTest extends TestCase
{
    private string $privateKey = '';
    private string $publicKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $this->privateKey);
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);
        $this->publicKey = $details['key'];
    }

    public function test_valid_signed_manifest_is_accepted(): void
    {
        config(['release.public_key' => $this->publicKey]);
        self::assertSame('1.2.3', app(ReleaseManifestVerifier::class)->verify($this->signedManifest())['version']);
    }

    public function test_verification_fails_closed_without_a_trusted_public_key(): void
    {
        config(['release.public_key' => '']);
        $this->expectException(RuntimeException::class);
        app(ReleaseManifestVerifier::class)->verify($this->signedManifest());
    }

    public function test_modified_manifest_is_rejected_after_signing(): void
    {
        config(['release.public_key' => $this->publicKey]);
        $manifest = $this->signedManifest();
        $manifest['version'] = '9.9.9';
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseManifestVerifier::class)->verify($manifest);
    }

    public function test_path_traversal_and_protected_paths_are_rejected(): void
    {
        config(['release.public_key' => $this->publicKey]);
        foreach (['../.env', '.env', '.env.production', 'storage/app/private/secret.pdf', 'public/uploads/customer.pdf', 'config/app.php', 'app/../../.env'] as $path) {
            try {
                app(ReleaseManifestVerifier::class)->verify($this->signedManifest($path));
                self::fail("Unsafe path [{$path}] was accepted.");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function test_duplicate_paths_are_rejected_even_with_a_valid_signature(): void
    {
        config(['release.public_key' => $this->publicKey]);
        $manifest = $this->signedManifest();
        $manifest['files'][] = $manifest['files'][0];
        $manifest = $this->sign($manifest);
        $this->expectException(InvalidArgumentException::class);
        app(ReleaseManifestVerifier::class)->verify($manifest);
    }


    public function test_explicit_signed_deletion_inventory_is_accepted(): void
    {
        config(['release.public_key' => $this->publicKey]);
        $manifest = $this->signedManifest();
        unset($manifest['signature']);
        $manifest['deletions'] = ['app/Obsolete.php'];
        $verified = app(ReleaseManifestVerifier::class)->verify($this->sign($manifest));
        self::assertSame(['app/Obsolete.php'], $verified['deletions']);
    }

    public function test_unsafe_duplicate_and_overlapping_deletion_paths_are_rejected(): void
    {
        config(['release.public_key' => $this->publicKey]);
        foreach (['../.env', '.env', 'config/app.php', 'manifest.json', 'app/Example.php', 'app/Example.php/child.php'] as $path) {
            $manifest = $this->signedManifest();
            unset($manifest['signature']);
            $manifest['deletions'] = [$path];
            try {
                app(ReleaseManifestVerifier::class)->verify($this->sign($manifest));
                self::fail("Unsafe or conflicting deletion path [{$path}] was accepted.");
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }


    private function signedManifest(string $path = 'app/Example.php'): array
    {
        return $this->sign([
            'schema_version' => 1,
            'product' => 'NEXORA GLOBAL',
            'release_id' => 'nexora-test-001',
            'version' => '1.2.3',
            'released_at' => '2026-12-01T12:00:00Z',
            'minimum_php' => '8.3',
            'required_extensions' => ['json', 'openssl'],
            'files' => [['path' => $path, 'sha256' => hash('sha256', 'fixture'), 'size' => 7]],
        ]);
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
