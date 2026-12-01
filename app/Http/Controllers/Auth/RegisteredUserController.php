<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Models\Document;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class RegisteredUserController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'documents' => ['nullable', 'array', 'max:5'],
            'documents.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt', 'max:20480'],
        ]);

        $files = $request->file('documents', []);
        unset($validated['documents']);
        $storedPaths = [];
        try {
            $user = DB::transaction(function () use ($validated, $files, &$storedPaths): User {
                $user = User::create($validated);
                $buyer = Role::query()->where('slug', 'buyer')->firstOrFail();
                $user->roles()->attach($buyer->id, ['assigned_at' => now()]);
                foreach ($files as $file) {
                    $path = $file->store('documents/registration/'.date('Y/m'), 'local');
                    if (! $path) {
                        throw new \RuntimeException('Registration document could not be stored.');
                    }
                    $storedPaths[] = $path;
                    Document::query()->create([
                        'documentable_type' => 'customer', 'documentable_id' => $user->id,
                        'uploaded_by' => $user->id, 'title' => mb_substr($file->getClientOriginalName(), 0, 190),
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'storage_disk' => 'local', 'storage_path' => $path,
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'extension' => strtolower($file->getClientOriginalExtension()),
                        'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()),
                        'category' => 'registration', 'visibility' => 'customer_shared',
                    ]);
                }
                return $user;
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        if (! $request->expectsJson()) {
            return redirect()->route('login')->with('status', 'Account created. Please verify your email before using restricted account features.');
        }

        return response()->json([
            'message' => 'Account created. Please verify your email before using restricted account features.',
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email],
        ], 201);
    }
}
