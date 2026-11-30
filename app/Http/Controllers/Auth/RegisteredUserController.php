<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Auth;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Role;
use App\\Models\\User;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\Rules\\Password;

class RegisteredUserController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);

        $user = DB::transaction(function () use ($validated): User {
            $user = User::create($validated);
            $buyerRole = Role::query()->where('slug', 'buyer')->firstOrFail();
            $user->roles()->attach($buyerRole->id, ['assigned_at' => now()]);

            return $user;
        });

        return response()->json([
            'message' => 'Account created. Please verify your email before using restricted account features.',
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
        ], 201);
    }
}
