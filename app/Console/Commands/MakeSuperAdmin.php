<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class MakeSuperAdmin extends Command
{
    protected $signature = 'nexora:make-admin';

    protected $description = 'Create the first NEXORA GLOBAL super administrator from the server CLI';

    public function handle(): int
    {
        $name = (string) $this->ask('Administrator name');
        $email = (string) $this->ask('Administrator email');
        $password = (string) $this->secret('Administrator password');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $password],
            [
                'name' => ['required', 'string', 'max:160'],
                'email' => ['required', 'email', 'max:190', 'unique:users,email'],
                'password' => ['required', Password::min(14)->letters()->mixedCase()->numbers()->symbols()],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
            ]);

            $role = Role::query()->where('slug', 'super-admin')->firstOrFail();
            $user->roles()->attach($role->id, ['assigned_at' => now()]);
        });

        $this->info('Super administrator created successfully.');

        return self::SUCCESS;
    }
}
