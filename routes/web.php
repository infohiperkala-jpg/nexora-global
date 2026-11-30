<?php

declare(strict_types=1);

use App\\Http\\Controllers\\Auth\\AuthenticatedSessionController;
use App\\Http\\Controllers\\Auth\\RegisteredUserController;
use Illuminate\\Support\\Facades\\Route;

Route::get('/', function () {
    return response()->json([
        'application' => config('app.name'),
        'status' => 'foundation-ready',
        'message' => 'NEXORA GLOBAL application foundation is running.',
    ]);
})->name('home');

Route::middleware('guest')->group(function (): void {
    Route::post('/register', [RegisteredUserController::class, 'store'])->name('register.store');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('login.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/me', function () {
        $user = request()->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles()->pluck('slug'),
        ]);
    })->name('me');
});
