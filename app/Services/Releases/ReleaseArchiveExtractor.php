<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseUpload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use ZipArchive;

class ReleaseArchiveExtractor
{
    public function __construct(private readonly ReleaseArchiveInspector $inspector)
    {
    }

    /**
     * Extract a verified archive into a private, isolated directory only.
     * This service never writes into the live application or public web root.
     */
    public function extract(string $uuid): ReleaseUpload
    {
        $initial = ReleaseUpload::query()->where('upload_uuid', $uuid)->firstOrFail();
        if ($initial->status !== 'verified' || ! is_array($initial->verified_manifest)) {
            throw new InvalidArgumentException('Only a signed and verified release archive can be extracted.');
        }

        $directory = "release-staging/{$uuid}";
        $absoluteDirectory = Storage::disk('local')->path($directory);
        if (is_link($absoluteDirectory)) {
            throw new RuntimeException('The private release staging directory cannot be a symbolic link.');
        }
        Storage::disk('local')->makeDirectory($directory);

        $lockPath = Storage::disk('local')->path("{$directory}/assembly.lock");
        if (is_link($lockPath)) {
            throw new RuntimeException('The private release assembly lock cannot be a symbolic link.');
        }
        $lock = fopen($lockPath, 'c+b');
        if ($lock === false) {
            throw new RuntimeException('Unable to open the private release extraction lock.');
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new RuntimeException('Unable to acquire the private release extraction lock.');
            }

            $upload = ReleaseUpload::query()->where('upload_uuid', $uuid)->firstOrFail();
            if ($upload->status !== 'verified' || ! is_array($upload->verified_manifest)) {
                throw new InvalidArgumentException('Only a signed and verified release archive can be extracted.');
            }
            if ($upload->extraction_path !== null && $upload->extracted_at !== null) {
                $expectedPath = "{$directory}/extracted";
                $existing = Storage::disk('local')->path($upload->extraction_path);
                if ($upload->extraction_path === $expectedPath && is_dir($existing) && ! is_link($existing)) {
                    $this->assertExistingExtractionMatches($existing, $upload->verified_manifest);
                    return $upload;
                }
                throw new RuntimeException('The recorded private extraction directory is missing or unsafe.');
            }

            $archiveRelative = "release-staging/{$uuid}/package.zip";
            if ($upload->archive_path !== $archiveRelative) {
                throw new InvalidArgumentException('The verified archive path does not match its private upload session.');
            }
            $archivePath = Storage::disk('local')->path($archiveRelative);
            if (is_link($archivePath) || ! is_file($archivePath) || ! is_readable($archivePath)) {
                throw new RuntimeException('The verified release archive is missing or unsafe.');
            }

            $archiveHash = hash_file('sha256', $archivePath);
            if (! is_string($archiveHash) || ! hash_equals($upload->expected_sha256, $archiveHash)) {
                throw new InvalidArgumentException('The verified archive has changed since signature inspection.');
            }

            $manifest = $this->inspector->inspect($archivePath);
            if ($this->canonicalJson($manifest) !== $this->canonicalJson($upload->verified_manifest)) {
                throw new InvalidArgumentException('The archive manifest differs from the previously verified manifest.');
            }

            $temporaryRelative = "{$directory}/extracting";
            $finalRelative = "{$directory}/extracted";
            $temporaryPath = Storage::disk('local')->path($temporaryRelative);
            $finalPath = Storage::disk('local')->path($finalRelative);

            if (is_link($temporaryPath) || is_link($finalPath)) {
                throw new RuntimeException('A private extraction target is a symbolic link.');
            }
            Storage::disk('local')->deleteDirectory($temporaryRelative);
            Storage::disk('local')->deleteDirectory($finalRelative);
            if (! mkdir($temporaryPath, 0700, true) && ! is_dir($temporaryPath)) {
                throw new RuntimeException('Unable to create the private extraction directory.');
            }

            $zip = new ZipArchive();
            $opened = $zip->open($archivePath, ZipArchive::RDONLY);
            if ($opened !== true) {
                Storage::disk('local')->deleteDirectory($temporaryRelative);
                throw new InvalidArgumentException('The verified release archive cannot be reopened for extraction.');
            }

            try {
                foreach ($manifest['files'] as $file) {
                    $this->extractFile($zip, $temporaryPath, $file);
                }
            } catch (Throwable $exception) {
                $zip->close();
                Storage::disk('local')->deleteDirectory($temporaryRelative);
                throw $exception;
            }
            $zip->close();

            if (is_link($finalPath) || file_exists($finalPath) || ! rename($temporaryPath, $finalPath)) {
                Storage::disk('local')->deleteDirectory($temporaryRelative);
                throw new RuntimeException('Unable to atomically publish the private extracted release tree.');
            }

            try {
                return DB::transaction(function () use ($upload, $finalRelative): ReleaseUpload {
                    $record = ReleaseUpload::query()->whereKey($upload->id)->lockForUpdate()->firstOrFail();
                    if ($record->status !== 'verified' || $record->extraction_path !== null) {
                        throw new RuntimeException('Release upload state changed during private extraction.');
                    }
                    $record->update([
                        'extraction_path' => $finalRelative,
                        'extracted_at' => now(),
                    ]);
                    return $record->refresh();
                });
            } catch (Throwable $exception) {
                Storage::disk('local')->deleteDirectory($finalRelative);
                throw $exception;
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function extractFile(ZipArchive $zip, string $root, array $file): void
    {
        $relative = $file['path'];
        $segments = explode('/', $relative);
        $filename = array_pop($segments);
        $parent = $root;

        foreach ($segments as $segment) {
            $parent .= DIRECTORY_SEPARATOR.$segment;
            if (is_link($parent)) {
                throw new InvalidArgumentException("Extraction parent is a symbolic link [{$relative}].");
            }
            if (! is_dir($parent) && ! mkdir($parent, 0700) && ! is_dir($parent)) {
                throw new RuntimeException("Unable to create a private extraction directory [{$relative}].");
            }
        }

        $target = $parent.DIRECTORY_SEPARATOR.$filename;
        if (is_link($target) || file_exists($target)) {
            throw new InvalidArgumentException("Extraction target already exists or is unsafe [{$relative}].");
        }

        $input = $zip->getStream($relative);
        if ($input === false) {
            throw new InvalidArgumentException("Verified ZIP entry cannot be opened [{$relative}].");
        }
        $output = fopen($target, 'xb');
        if ($output === false) {
            fclose($input);
            throw new RuntimeException("Unable to create a private extracted file [{$relative}].");
        }

        $context = hash_init('sha256');
        $written = 0;
        try {
            while (! feof($input)) {
                $buffer = fread($input, 1024 * 1024);
                if ($buffer === false) {
                    throw new RuntimeException("Unable to read verified ZIP entry [{$relative}].");
                }
                if ($buffer === '') {
                    if (! feof($input)) {
                        throw new RuntimeException("Verified ZIP entry stream stalled [{$relative}].");
                    }
                    break;
                }

                $length = strlen($buffer);
                if ($written > $file['size'] - $length) {
                    throw new InvalidArgumentException("Extracted file exceeds its signed size [{$relative}].");
                }

                $offset = 0;
                while ($offset < $length) {
                    $count = fwrite($output, substr($buffer, $offset));
                    if ($count === false || $count === 0) {
                        throw new RuntimeException("Unable to write private extracted file [{$relative}].");
                    }
                    $offset += $count;
                }

                hash_update($context, $buffer);
                $written += $length;
            }
        } catch (Throwable $exception) {
            fclose($input);
            fclose($output);
            @unlink($target);
            throw $exception;
        }

        fclose($input);
        if (! fclose($output)) {
            @unlink($target);
            throw new RuntimeException("Unable to close private extracted file [{$relative}].");
        }

        $actualHash = hash_final($context);
        if ($written !== $file['size'] || ! hash_equals($file['sha256'], $actualHash)) {
            @unlink($target);
            throw new InvalidArgumentException("Extracted file checksum or size mismatch [{$relative}].");
        }
        chmod($target, 0600);
    }

    private function canonicalJson(array $value): string
    {
        return json_encode($this->sortRecursively($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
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

    private function assertExistingExtractionMatches(string $root, array $manifest): void
    {
        $expected = [];
        foreach ($manifest['files'] as $file) {
            $expected[$file['path']] = $file;
            $segments = explode('/', $file['path']);
            array_pop($segments);
            $parent = $root;
            foreach ($segments as $segment) {
                $parent .= DIRECTORY_SEPARATOR.$segment;
                if (is_link($parent)) {
                    throw new RuntimeException("A previously extracted release directory is a symbolic link [{$file['path']}].");
                }
            }
            $path = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file['path']);
            if (is_link($path) || ! is_file($path) || filesize($path) !== $file['size']) {
                throw new RuntimeException("A previously extracted release file is missing or unsafe [{$file['path']}].");
            }
            $hash = hash_file('sha256', $path);
            if (! is_string($hash) || ! hash_equals($file['sha256'], $hash)) {
                throw new RuntimeException("A previously extracted release file has changed [{$file['path']}].");
            }
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        $seen = [];
        foreach ($iterator as $item) {
            if ($item->isLink()) {
                throw new RuntimeException('A previously extracted release tree contains a symbolic link.');
            }
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), strlen($root) + 1));
            if ($item->isFile()) {
                if (! isset($expected[$relative])) {
                    throw new RuntimeException("A previously extracted release tree contains an unexpected file [{$relative}].");
                }
                $seen[$relative] = true;
            } elseif ($item->isDir()) {
                $prefix = $relative.'/';
                $belongs = false;
                foreach (array_keys($expected) as $expectedPath) {
                    if (str_starts_with($expectedPath, $prefix)) {
                        $belongs = true;
                        break;
                    }
                }
                if (! $belongs) {
                    throw new RuntimeException("A previously extracted release tree contains an unexpected directory [{$relative}].");
                }
            } else {
                throw new RuntimeException('A previously extracted release tree contains a special filesystem entry.');
            }
        }

        if (count($seen) !== count($expected)) {
            throw new RuntimeException('The previously extracted release tree does not match the signed inventory.');
        }
    }


}
