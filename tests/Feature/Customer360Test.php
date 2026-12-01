<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Customer360Test extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_open_customer_360_profile(): void
    {
        $admin = User::query()->create(['name' => 'Admin', 'email' => 'admin-c360@example.test', 'password' => 'password']);
        $customer = User::query()->create(['name' => 'Customer', 'email' => 'customer-c360@example.test', 'password' => 'password']);
        $role = Role::query()->firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $admin->roles()->attach($role->id, ['assigned_at' => now()]);

        $this->actingAs($admin)
            ->get(route('admin.customers.show', $customer))
            ->assertOk()
            ->assertSee('Customer 360')
            ->assertSee('Digital archive')
            ->assertSee('Customer accounting subledger');
    }

    public function test_non_admin_cannot_open_customer_360_profile(): void
    {
        $user = User::query()->create(['name' => 'Regular User', 'email' => 'regular-c360@example.test', 'password' => 'password']);
        $customer = User::query()->create(['name' => 'Customer', 'email' => 'customer2-c360@example.test', 'password' => 'password']);

        $this->actingAs($user)->get(route('admin.customers.show', $customer))->assertForbidden();
    }
}
