<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Services\Releases\ReleaseChunkUploadService;
use App\Services\Releases\ReleaseArchiveInspector;

Artisan::command('nexora:about', function (): void {
    $this->info('NEXORA GLOBAL marketplace foundation');
})->purpose('Display basic NEXORA application information');


Artisan::command('releases:prune-uploads', function (ReleaseChunkUploadService $service): void {
    $count = $service->pruneExpired();
    $this->info("Expired release upload sessions cleaned: {$count}");
})->purpose('Delete expired private release upload chunks');

Schedule::command('releases:prune-uploads')->hourly()->withoutOverlapping();

Artisan::command('releases:recover-assemblies', function (ReleaseChunkUploadService $service, ReleaseArchiveInspector $inspector): void {
    $result = $service->recoverInterruptedAssemblies($inspector);
    $this->info("Interrupted release assemblies recovered: {$result['recovered']}; rejected: {$result['rejected']}; skipped: {$result['skipped']}");
})->purpose('Verify or reject interrupted private release archive assemblies');

Schedule::command('releases:recover-assemblies')->everyTenMinutes()->withoutOverlapping();
