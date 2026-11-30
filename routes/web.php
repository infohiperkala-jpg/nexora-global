<?php

declare(strict_types=1);

use Illuminate\\Support\\Facades\\Route;

Route::get('/', function () {
    return response()->json([
        'application' => config('app.name'),
        'status' => 'foundation-ready',
        'message' => 'NEXORA GLOBAL application foundation is running.',
    ]);
})->name('home');
