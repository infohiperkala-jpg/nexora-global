<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class VersionUpdateController extends Controller
{
    public function index(): View
    {
        $diskPath = storage_path();
        $freeBytes = @disk_free_space($diskPath);
        $totalBytes = @disk_total_space($diskPath);

        return view('admin.version-updates.index', [
            'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: 'unknown',
            'phpVersion' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'uploadLimit' => $this->iniBytes('upload_max_filesize'),
            'postLimit' => $this->iniBytes('post_max_size'),
            'memoryLimit' => ini_get('memory_limit') ?: 'unknown',
            'maxExecutionTime' => ini_get('max_execution_time') ?: 'unknown',
            'maxInputTime' => ini_get('max_input_time') ?: 'unknown',
            'freeDisk' => is_int($freeBytes) || is_float($freeBytes) ? $this->formatBytes((float) $freeBytes) : 'Unavailable',
            'totalDisk' => is_int($totalBytes) || is_float($totalBytes) ? $this->formatBytes((float) $totalBytes) : 'Unavailable',
            'storageWritable' => is_writable($diskPath),
            'releaseUploadChunkBytes' => (int) config('release.upload.max_chunk_bytes', 8388608),
            'releaseUploadMaxBytes' => (int) config('release.upload.max_total_bytes', 2147483648),
            'releaseTrustKeyConfigured' => trim((string) config('release.public_key', '')) !== '',
            'extensions' => [
                'fileinfo' => extension_loaded('fileinfo'),
                'json' => extension_loaded('json'),
                'openssl' => extension_loaded('openssl'),
                'pdo' => extension_loaded('pdo'),
                'zip' => extension_loaded('zip'),
            ],
        ]);
    }

    private function iniBytes(string $key): array
    {
        $raw = trim((string) ini_get($key));

        if ($raw === '') {
            return ['raw' => 'unknown', 'bytes' => null];
        }

        $value = strtolower($raw);
        $number = (float) $value;
        $suffix = substr($value, -1);

        $bytes = match ($suffix) {
            'g' => $number * 1024 * 1024 * 1024,
            'm' => $number * 1024 * 1024,
            'k' => $number * 1024,
            default => is_numeric($value) ? (float) $value : null,
        };

        return ['raw' => $raw, 'bytes' => $bytes === null ? null : (int) $bytes];
    }

    private function formatBytes(float $bytes): string
    {
        if ($bytes >= 1024 ** 3) {
            return number_format($bytes / (1024 ** 3), 2).' GB';
        }

        if ($bytes >= 1024 ** 2) {
            return number_format($bytes / (1024 ** 2), 1).' MB';
        }

        return number_format($bytes / 1024, 1).' KB';
    }
}
