<?php

declare(strict_types=1);

namespace App\Services\Releases;

use InvalidArgumentException;
use RuntimeException;

class ReleaseManifestVerifier
{
    private const ALGORITHM = 'RSA-SHA256';

    public function verify(array $manifest): array
    {
        $publicKey = trim((string) config('release.public_key', ''));
        if ($publicKey === '') {
            throw new RuntimeException('Release verification is disabled: no trusted public key is configured.');
        }

        $signature = $manifest['signature'] ?? null;
        if (! is_array($signature) || ($signature['algorithm'] ?? null) !== self::ALGORITHM || ! is_string($signature['value'] ?? null)) {
            throw new InvalidArgumentException('A detached RSA-SHA256 release signature is required.');
        }

        $this->validateManifest($manifest);
        $decodedSignature = base64_decode($signature['value'], true);
        if ($decodedSignature === false || $decodedSignature === '') {
            throw new InvalidArgumentException('The release signature is not valid base64.');
        }

        $key = openssl_pkey_get_public($publicKey);
        if ($key === false) {
            throw new RuntimeException('The configured release public key is invalid.');
        }
        $keyDetails = openssl_pkey_get_details($key);
        if (! is_array($keyDetails) || ($keyDetails['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            openssl_free_key($key);
            throw new RuntimeException('The configured release public key must be RSA.');
        }

        $unsigned = $manifest;
        unset($unsigned['signature']);
        $verified = openssl_verify($this->canonicalJson($unsigned), $decodedSignature, $key, OPENSSL_ALGO_SHA256);
        openssl_free_key($key);

        if ($verified !== 1) {
            throw new InvalidArgumentException('Release signature verification failed.');
        }

        return $manifest;
    }

    private function validateManifest(array $manifest): void
    {
        $allowedKeys = ['schema_version', 'product', 'release_id', 'version', 'released_at', 'minimum_php', 'maximum_php', 'required_extensions', 'files', 'deletions', 'signature'];
        if (array_diff(array_keys($manifest), $allowedKeys) !== []) {
            throw new InvalidArgumentException('Release manifest contains unsupported fields.');
        }

        if (($manifest['schema_version'] ?? null) !== 1 || ($manifest['product'] ?? null) !== 'NEXORA GLOBAL') {
            throw new InvalidArgumentException('Unsupported schema or invalid product identifier.');
        }

        foreach (['release_id', 'version', 'minimum_php', 'released_at'] as $field) {
            if (! is_string($manifest[$field] ?? null) || trim($manifest[$field]) === '') {
                throw new InvalidArgumentException("Release manifest field [{$field}] is required.");
            }
        }

        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{2,79}$/D', $manifest['release_id'])) {
            throw new InvalidArgumentException('Release identifier format is invalid.');
        }
        if (! preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-[0-9A-Za-z.-]+)?(?:\+[0-9A-Za-z.-]+)?$/D', $manifest['version'])) {
            throw new InvalidArgumentException('Release version must use semantic versioning.');
        }
        if (! preg_match('/^\d+\.\d+(?:\.\d+)?$/D', $manifest['minimum_php'])) {
            throw new InvalidArgumentException('Minimum PHP version is invalid.');
        }
        if (isset($manifest['maximum_php']) && (! is_string($manifest['maximum_php']) || ! preg_match('/^\d+\.\d+(?:\.\d+)?$/D', $manifest['maximum_php']))) {
            throw new InvalidArgumentException('Maximum PHP version is invalid.');
        }
        if (version_compare(PHP_VERSION, $manifest['minimum_php'], '<') || (isset($manifest['maximum_php']) && version_compare(PHP_VERSION, $manifest['maximum_php'], '>'))) {
            throw new InvalidArgumentException('This release is not compatible with the current PHP runtime.');
        }
        if (strtotime($manifest['released_at']) === false) {
            throw new InvalidArgumentException('Release timestamp is invalid.');
        }
        if (($manifest['signature']['algorithm'] ?? null) !== self::ALGORITHM) {
            throw new InvalidArgumentException('Only RSA-SHA256 signatures are supported.');
        }

        $extensions = $manifest['required_extensions'] ?? null;
        if (! is_array($extensions) || ! array_is_list($extensions)) {
            throw new InvalidArgumentException('Required PHP extensions must be a list.');
        }
        foreach ($extensions as $extension) {
            if (! is_string($extension) || ! preg_match('/^[a-zA-Z0-9_]+$/D', $extension)) {
                throw new InvalidArgumentException('Required extension name is invalid.');
            }
            if (! extension_loaded($extension)) {
                throw new InvalidArgumentException("Required PHP extension [{$extension}] is not loaded.");
            }
        }

        $files = $manifest['files'] ?? null;
        if (! is_array($files) || ! array_is_list($files) || $files === []) {
            throw new InvalidArgumentException('Release file inventory must be a non-empty list.');
        }
        $seen = [];
        $filePaths = [];
        foreach ($files as $file) {
            if (! is_array($file) || ! is_string($file['path'] ?? null) || ! is_string($file['sha256'] ?? null) || ! is_int($file['size'] ?? null) || $file['size'] < 0) {
                throw new InvalidArgumentException('Each inventory item needs path, SHA-256 and non-negative size.');
            }
            if (array_diff(array_keys($file), ['path', 'sha256', 'size']) !== []) {
                throw new InvalidArgumentException('Release inventory item contains unsupported fields.');
            }
            $path = $file['path'];
            if ($this->isUnsafePath($path)) {
                throw new InvalidArgumentException("Unsafe or protected release path [{$path}].");
            }
            $normalized = strtolower($path);
            if (isset($seen[$normalized])) {
                throw new InvalidArgumentException("Duplicate release path [{$path}].");
            }
            $seen[$normalized] = true;
            $filePaths[] = $path;
            if (! preg_match('/^[a-f0-9]{64}$/D', $file['sha256'])) {
                throw new InvalidArgumentException("Invalid SHA-256 digest for [{$path}].");
            }
        }

        $deletions = $manifest['deletions'] ?? [];
        $maxEntries = (int) config('release.archive.max_entries', 10001);
        if (! is_array($deletions) || ! array_is_list($deletions) || count($files) + count($deletions) + 1 > $maxEntries) {
            throw new InvalidArgumentException('Release deletions must be a list of relative file paths.');
        }
        $allPaths = $filePaths;
        foreach ($deletions as $path) {
            if (! is_string($path) || strtolower($path) === 'manifest.json' || $this->isUnsafePath($path)) {
                throw new InvalidArgumentException('Release deletion contains an unsafe or protected path.');
            }
            $normalized = strtolower($path);
            if (isset($seen[$normalized])) {
                throw new InvalidArgumentException("Release deletion duplicates a file or another path [{$path}].");
            }
            $seen[$normalized] = true;
            $allPaths[] = $path;
        }
        foreach ($allPaths as $path) {
            $segments = explode('/', strtolower($path));
            array_pop($segments);
            $prefix = '';
            foreach ($segments as $segment) {
                $prefix = $prefix === '' ? $segment : $prefix.'/'.$segment;
                if (isset($seen[$prefix])) {
                    throw new InvalidArgumentException('Release inventory contains a file path that conflicts with a nested file or deletion.');
                }
            }
        }
    }

    private function isUnsafePath(string $path): bool
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            return true;
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return true;
            }
        }
        $lower = strtolower($path);
        $segments = explode('/', $lower);
        foreach ($segments as $segment) {
            if ($segment === '.env' || str_starts_with($segment, '.env.')) {
                return true;
            }
        }
        foreach (['storage/', 'public/storage', 'public/uploads/', 'bootstrap/cache/', 'vendor/', 'config/', 'database/sql/', 'deploy/cpanel/'] as $prefix) {
            if ($lower === rtrim($prefix, '/') || str_starts_with($lower, $prefix)) {
                return true;
            }
        }
        return in_array($lower, ['.htaccess', '.user.ini', 'public/.htaccess'], true);
    }

    private function canonicalJson(array $value): string
    {
        $normalized = $this->sortRecursively($value);
        return json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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
