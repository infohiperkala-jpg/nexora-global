<?php

declare(strict_types=1);

use Illuminate\\Support\\Facades\\Artisan;

Artisan::command('nexora:about', function (): void {
    $this->info('NEXORA GLOBAL marketplace foundation');
})->purpose('Display basic NEXORA application information');
