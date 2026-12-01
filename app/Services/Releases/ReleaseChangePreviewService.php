<?php

declare(strict_types=1);

namespace App\Services\Releases;

use App\Models\ReleaseUpload;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

class ReleaseChangePreviewService
{
    public function __construct(private readonly ReleaseArchiveInspector $inspector)
    {
    }

    /**
     * Build a read-only comparison between a verified private release tree and
     * the current application. No files or database rows are changed.
     */
    public function preview(string $uuid, int $page = 1, int $perPage = 100): array
    {
        $page = max(1, $page);
        $perPage = min(10000, max(1, $perPage));
        $upload = ReleaseUpload::query()->where('upload_uuid', $uuid)->firstOrFail();
        if ($upload->status !== 'verified' || ! is_array($upload->verified_manifest)) {
            throw new InvalidArgumentException('Only a verified release can be previewed.');
        }

        $expectedExtraction = "release-staging/{$uuid}/extracted";
        if ($upload->extraction_path !== $expectedExtraction || $upload->extracted_at === null) {
            throw new InvalidArgumentException('Extract the verified package into private staging before previewing changes.');
        }

        $archiveRelative = "release-staging/{$uuid}/package.zip";
        if ($upload->archive_path !== $archiveRelative) {
            throw new RuntimeException('The verified archive path is not the expected private session path.');
        }
        $archive = Storage::disk('local')->path($archiveRelative);
        if (is_link($archive) || ! is_file($archive) || ! is_readable($archive)) {
            throw new RuntimeException('The original verified archive is missing or unsafe.');
        }
        $archiveHash = hash_file('sha256', $archive);
        if (! is_string($archiveHash) || ! hash_equals($upload->expected_sha256, $archiveHash)) {
            throw new RuntimeException('The original archive has changed since verification.');
        }
        $manifest = $this->inspector->inspect($archive);
        if ($this->canonicalJson($manifest) !== $this->canonicalJson($upload->verified_manifest)) {
            throw new RuntimeException('The archive manifest differs from the verified release record.');
        }

        $staging = Storage::disk('local')->path($expectedExtraction);
        if (is_link($staging) || ! is_dir($staging) || ! is_readable($staging)) {
            throw new RuntimeException('The private extracted release tree is missing or unsafe.');
        }
        $stagingRoot = realpath($staging);
        if ($stagingRoot === false) {
            throw new RuntimeException('Unable to resolve the private extracted release tree.');
        }

        $this->assertStagingTreeMatches($stagingRoot, $manifest['files']);

        $applicationRoot = realpath(base_path());
        if ($applicationRoot === false || is_link(base_path())) {
            throw new RuntimeException('Unable to resolve the live application root safely.');
        }
        $applicationRoot = rtrim($applicationRoot, DIRECTORY_SEPARATOR);

        $items = [];
        $counts = ['add' => 0, 'replace' => 0, 'unchanged' => 0, 'delete' => 0, 'delete_missing' => 0];
        $totalBytes = 0;

        foreach ($manifest['files'] as $file) {
            $relative = $file['path'];
            $stagedFile = $stagingRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $this->assertRegularContainedFile($stagingRoot, $stagedFile, $relative, 'staged');
            if (filesize($stagedFile) !== $file['size']) {
                throw new RuntimeException("Staged release file size changed [{$relative}].");
            }
            $stagedHash = hash_file('sha256', $stagedFile);
            if (! is_string($stagedHash) || ! hash_equals($file['sha256'], $stagedHash)) {
                throw new RuntimeException("Staged release file checksum changed [{$relative}].");
            }

            $target = $applicationRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $this->assertSafeTargetParents($applicationRoot, $target, $relative);

            if (is_link($target)) {
                throw new RuntimeException("Live target is a symbolic link; preview stopped [{$relative}].");
            }
            if (! file_exists($target)) {
                $action = 'add';
                $currentSize = null;
                $currentHash = null;
            } else {
                if (! is_file($target) || ! is_readable($target)) {
                    throw new RuntimeException("Live target is not a readable regular file [{$relative}].");
                }
                $currentSize = filesize($target);
                $currentHash = hash_file('sha256', $target);
                if (! is_string($currentHash)) {
                    throw new RuntimeException("Unable to hash live target [{$relative}].");
                }
                $action = ($currentSize === $file['size'] && hash_equals($file['sha256'], $currentHash))
                    ? 'unchanged'
                    : 'replace';
            }

            $counts[$action]++;
            $totalBytes += $file['size'];
            $items[] = [
                'path' => $relative,
                'action' => $action,
                'release_size' => $file['size'],
                'release_sha256' => $file['sha256'],
                'current_size' => $currentSize,
                'current_sha256' => $currentHash,
            ];
        }

        $deletionItems = [];
        foreach (($manifest['deletions'] ?? []) as $relative) {
            $target = $applicationRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
            $this->assertSafeTargetParents($applicationRoot, $target, $relative);
            if (is_link($target)) {
                throw new RuntimeException("Live deletion target is a symbolic link; preview stopped [{$relative}].");
            }
            if (! file_exists($target)) {
                $action = 'delete_missing';
                $currentSize = null;
                $currentHash = null;
            } else {
                if (! is_file($target) || ! is_readable($target)) {
                    throw new RuntimeException("Live deletion target is not a readable regular file [{$relative}].");
                }
                $currentSize = filesize($target);
                $currentHash = hash_file('sha256', $target);
                if (! is_string($currentHash)) {
                    throw new RuntimeException("Unable to hash live deletion target [{$relative}].");
                }
                $action = 'delete';
            }
            $counts[$action]++;
            $deletionItems[] = [
                'path' => $relative,
                'action' => $action,
                'release_size' => null,
                'release_sha256' => null,
                'current_size' => $currentSize,
                'current_sha256' => $currentHash,
            ];
            $items[] = end($deletionItems);
        }

        return [
            'upload_id' => $upload->upload_uuid,
            'release_id' => $manifest['release_id'],
            'version' => $manifest['version'],
            'generated_at' => now()->toIso8601String(),
            'summary' => [
                'files' => count($manifest['files']),
                'delete' => $counts['delete'],
                'delete_missing' => $counts['delete_missing'],
                'operations' => count($items),
                'add' => $counts['add'],
                'replace' => $counts['replace'],
                'unchanged' => $counts['unchanged'],
                'release_bytes' => $totalBytes,
            ],
            'changes' => array_slice($items, ($page - 1) * $perPage, $perPage),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => count($items),
                'last_page' => max(1, (int) ceil(count($items) / $perPage)),
            ],
            'deletions' => $deletionItems,
            'read_only' => true,
            'applied' => false,
        ];
    }

    private function assertRegularContainedFile(string $root, string $file, string $relative, string $label): void
    {
        $segments = explode('/', $relative);
        array_pop($segments);
        $parent = $root;
        foreach ($segments as $segment) {
            $parent .= DIRECTORY_SEPARATOR.$segment;
            if (is_link($parent) || ! is_dir($parent)) {
                throw new RuntimeException(ucfirst($label)." release path is missing or unsafe [{$relative}].");
            }
            $resolved = realpath($parent);
            if ($resolved === false || ! str_starts_with($resolved.DIRECTORY_SEPARATOR, $root.DIRECTORY_SEPARATOR)) {
                throw new RuntimeException(ucfirst($label)." release path escapes its root [{$relative}].");
            }
        }
        if (is_link($file) || ! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException(ucfirst($label)." release file is missing or unsafe [{$relative}].");
        }
    }

    private function assertSafeTargetParents(string $root, string $target, string $relative): void
    {
        $segments = explode('/', $relative);
        array_pop($segments);
        $parent = $root;
        foreach ($segments as $segment) {
            $parent .= DIRECTORY_SEPARATOR.$segment;
            if (is_link($parent)) {
                throw new RuntimeException("Live target parent is a symbolic link [{$relative}].");
            }
            if (file_exists($parent) && ! is_dir($parent)) {
                throw new RuntimeException("Live target parent is not a directory [{$relative}].");
            }
            if (is_dir($parent)) {
                $resolved = realpath($parent);
                if ($resolved === false || ! str_starts_with($resolved.DIRECTORY_SEPARATOR, $root.DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException("Live target parent escapes the application root [{$relative}].");
                }
            }
        }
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

    private function assertStagingTreeMatches(string $root, array $files): void
    {
        $expected = [];
        foreach ($files as $file) {
            $expected[$file['path']] = true;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isLink()) {
                throw new RuntimeException('The private staging tree contains a symbolic link.');
            }
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($item->getPathname(), strlen($root) + 1));
            if ($item->isFile() && ! isset($expected[$relative])) {
                throw new RuntimeException("The private staging tree contains an unexpected file [{$relative}].");
            }
            if ($item->isDir()) {
                $prefix = $relative.'/';
                $belongs = false;
                foreach (array_keys($expected) as $path) {
                    if (str_starts_with($path, $prefix)) {
                        $belongs = true;
                        break;
                    }
                }
                if (! $belongs) {
                    throw new RuntimeException("The private staging tree contains an unexpected directory [{$relative}].");
                }
            }
            if (! $item->isFile() && ! $item->isDir()) {
                throw new RuntimeException('The private staging tree contains a special filesystem entry.');
            }
        }
    }


}
