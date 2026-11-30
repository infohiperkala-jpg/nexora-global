<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->primary(['user_id', 'role_id']);
        });

        $now = now();
        DB::table('roles')->insert([
            ['name' => 'Buyer', 'slug' => 'buyer', 'description' => 'Standard marketplace customer', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Vendor', 'slug' => 'vendor', 'description' => 'Approved marketplace seller', 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Super Admin', 'slug' => 'super-admin', 'description' => 'Platform-wide administrator', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
    }
};
