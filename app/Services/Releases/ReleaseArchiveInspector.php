<?php

declare(strict_types=1);

namespace App\Services\Releases;

use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

class ReleaseArchiveInspector
{
    public function __construct(private readonly ReleaseManifestVerifier $verifier)
    {
    }

    /**
     * Inspect a private ZIP without extracting it. Returns the verified manifest
     * only after every regular file has been matched and streamed through SHA-256.
     */
    public function inspect(string $archivePath): array
    {
        if (! extension_loaded('zip') || ! class_exists(ZipArchive::class)) {
            throw new RuntimeException('ZIP inspection is unavailable: PHP ext-zip is not loaded.');
        }
        if ($archivePath === '' || is_link($archivePath) || ! is_file($archivePath) || ! is_readable($archivePath)) {
            throw new InvalidArgumentException('The release archive must be an existing readable regular file.');
        }

        $limits = config('release.archive', []);
        $archiveBytes = filesize($archivePath);
        $maxArchiveBytes = (int) ($limits['max_archive_bytes'] ?? 2147483648);
        if ($archiveBytes === false || $archiveBytes < 1 || $archiveBytes > $maxArchiveBytes) {
            throw new InvalidArgumentException('Release archive size is outside the configured limit.');
        }

        $zip = new ZipArchive();
        $opened = $zip->open($archivePath, ZipArchive::RDONLY);
        if ($opened !== true) {
            throw new InvalidArgumentException('The uploaded file is not a readable ZIP archive.');
        }

        try {
            return $this->inspectOpenedArchive($zip, $limits);
        } finally {
            $zip->close();
        }
    }

    private function inspectOpenedArchive(ZipArchive $zip, array $limits): array
    {
        $maxEntries = (int) ($limits['max_entries'] ?? 10001);
        $maxExpandedBytes = (int) ($limits['max_expanded_bytes'] ?? 2147483648);
        $maxFileBytes = (int) ($limits['max_file_bytes'] ?? 536870912);
        $maxRatio = (int) ($limits['max_compression_ratio'] ?? 200);
        $maxManifestBytes = (int) ($limits['max_manifest_bytes'] ?? 1048576);

        if ($zip->numFiles < 2 || $zip->numFiles > $maxEntries) {
            throw new InvalidArgumentException('ZIP entry count is outside the configured limit.');
        }

        $manifestRaw = $zip->getFromName('manifest.json', $maxManifestBytes + 1);
        if (! is_string($manifestRaw) || strlen($manifestRaw) > $maxManifestBytes) {
            throw new InvalidArgumentException('The ZIP must contain a small root manifest.json file.');
        }
        try {
            $manifest = json_decode($manifestRaw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new InvalidArgumentException('The archive manifest is not valid JSON.', previous: $exception);
        }
        if (! is_array($manifest)) {
            throw new InvalidArgumentException('The archive manifest must be a JSON object.');
        }
        $manifest = $this->verifier->verify($manifest);

        $inventory = [];
        foreach ($manifest['files'] as $file) {
            if (strtolower($file['path']) === 'manifest.json') {
                throw new InvalidArgumentException('manifest.json is reserved for the signed archive manifest.');
            }
            $inventory[$file['path']] = $file;
        }
        $seen = [];
        $seenFiles = [];
        $expandedTotal = 0;

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $stat = $zip->statIndex($index, ZipArchive::FL_UNCHANGED);
            if (! is_array($stat) || ! is_string($stat['name'] ?? null)) {
                throw new InvalidArgumentException('ZIP contains an unreadable entry.');
            }
            $name = $stat['name'];
            $isDirectory = str_ends_with($name, '/');
            $path = $isDirectory ? substr($name, 0, -1) : $name;
            $this->assertSafeArchivePath($path);

            $folded = strtolower($path);
            if (isset($seen[$folded])) {
                throw new InvalidArgumentException("ZIP contains a duplicate or case-colliding path [{$path}].");
            }
            $seen[$folded] = true;

            $opsys = 0;
            $attributes = 0;
            if ($zip->getExternalAttributesIndex($index, $opsys, $attributes)) {
                $unixMode = ($attributes >> 16) & 0170000;
                if ($opsys === ZipArchive::OPSYS_UNIX && $unixMode !== 0 && $unixMode !== 0100000 && $unixMode !== 0040000) {
                    throw new InvalidArgumentException("ZIP contains a symlink or special file [{$path}].");
                }
                if ($isDirectory && $unixMode === 0100000) {
                    throw new InvalidArgumentException("ZIP directory metadata conflicts with its name [{$path}].");
                }
                if (! $isDirectory && $unixMode === 0040000) {
                    throw new InvalidArgumentException("ZIP file metadata identifies a directory [{$path}].");
                }
            }

            $flags = (int) ($stat['encryption_method'] ?? 0);
            if ($flags !== 0) {
                throw new InvalidArgumentException("Encrypted ZIP entries are not supported [{$path}].");
            }
            $method = (int) ($stat['comp_method'] ?? -1);
            if (! in_array($method, [ZipArchive::CM_STORE, ZipArchive::CM_DEFLATE], true)) {
                throw new InvalidArgumentException("Unsupported ZIP compression method [{$path}].");
            }

            $size = (int) ($stat['size'] ?? -1);
            $compressed = (int) ($stat['comp_size'] ?? -1);
            if ($size < 0 || $compressed < 0) {
                throw new InvalidArgumentException("ZIP entry size metadata is invalid [{$path}].");
            }
            if ($isDirectory) {
                if ($size !== 0 || $compressed !== 0) {
                    throw new InvalidArgumentException("ZIP directory entry contains data [{$path}].");
                }
                $this->assertDirectoryBelongsToInventory($path, $inventory);
                continue;
            }

            if ($path === 'manifest.json') {
                if (isset($seenFiles[$path]) || $size !== strlen($manifestRaw) || $size > $maxManifestBytes || ($size > 0 && ($compressed === 0 || $size / $compressed > $maxRatio))) {
                    throw new InvalidArgumentException('The root manifest entry is duplicated or inconsistent.');
                }
                $seenFiles[$path] = true;
                continue;
            }

            if (! isset($inventory[$path])) {
                throw new InvalidArgumentException("ZIP contains a file not listed in the signed inventory [{$path}].");
            }
            if ($size !== $inventory[$path]['size'] || $size > $maxFileBytes) {
                throw new InvalidArgumentException("ZIP file size does not match the inventory [{$path}].");
            }
            if ($expandedTotal > $maxExpandedBytes - $size) {
                throw new InvalidArgumentException('ZIP expanded size exceeds the configured limit.');
            }
            $expandedTotal += $size;
            if ($size > 0 && ($compressed === 0 || $size / $compressed > $maxRatio)) {
                throw new InvalidArgumentException("ZIP compression ratio exceeds the configured limit [{$path}].");
            }
            $this->assertEntryDigest($zip, $path, $inventory[$path]['sha256'], $size);
            $seenFiles[$path] = true;
        }

        if (count($seenFiles) !== count($inventory) + 1) {
            throw new InvalidArgumentException('ZIP is missing one or more files listed in the signed inventory.');
        }

        return $manifest;
    }

    private function assertEntryDigest(ZipArchive $zip, string $path, string $expectedHash, int $expectedSize): void
    {
        $stream = $zip->getStream($path);
        if ($stream === false) {
            throw new InvalidArgumentException("ZIP entry cannot be streamed [{$path}].");
        }

        $context = hash_init('sha256');
        $actualSize = 0;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) {
                    throw new InvalidArgumentException("ZIP entry read failed [{$path}].");
                }
                if ($chunk === '') {
                    if (! feof($stream)) {
                        throw new InvalidArgumentException("ZIP entry stream stalled [{$path}].");
                    }
                    break;
                }
                $length = strlen($chunk);
                if ($actualSize > $expectedSize - $length) {
                    throw new InvalidArgumentException("ZIP entry expands beyond its declared size [{$path}].");
                }
                $actualSize += $length;
                hash_update($context, $chunk);
            }
        } finally {
            fclose($stream);
        }

        $actualHash = hash_final($context);
        if ($actualSize !== $expectedSize || ! hash_equals($expectedHash, $actualHash)) {
            throw new InvalidArgumentException("ZIP entry checksum or expanded size mismatch [{$path}].");
        }
    }

    private function assertSafeArchivePath(string $path): void
    {
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path)) {
            throw new InvalidArgumentException('ZIP contains an absolute or malformed path.');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException("ZIP contains a traversal or malformed path [{$path}].");
            }
        }
    }

    private function assertDirectoryBelongsToInventory(string $directory, array $inventory): void
    {
        $prefix = $directory.'/';
        foreach (array_keys($inventory) as $path) {
            if (str_starts_with($path, $prefix)) {
                return;
            }
        }
        throw new InvalidArgumentException("ZIP contains an unexpected directory [{$directory}].");
    }
}
