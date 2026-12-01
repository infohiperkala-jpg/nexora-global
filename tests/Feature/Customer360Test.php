<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    public function test_customer_registration_can_file_identity_documents_into_customer_binder(): void
    {
        Storage::fake('local');
        Role::query()->firstOrCreate(['slug' => 'buyer'], ['name' => 'Buyer']);

        $response = $this->postJson(route('register.store'), [
            'name' => 'New customer',
            'email' => 'new-customer-binder@example.test',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
            'documents' => [UploadedFile::fake()->create('identity.pdf', 100, 'application/pdf')],
        ]);

        $response->assertCreated();
        $customer = User::query()->where('email', 'new-customer-binder@example.test')->firstOrFail();
        $document = Document::query()->where('documentable_type', 'customer')->where('documentable_id', $customer->id)->firstOrFail();
        $this->assertSame('registration', $document->category);
        $this->assertSame('customer_shared', $document->visibility);
        Storage::disk('local')->assertExists($document->storage_path);
    }

    public function test_customer_360_lists_registration_documents_in_the_unified_archive(): void
    {
        $admin = User::query()->create(['name' => 'Archive Admin', 'email' => 'archive-admin@example.test', 'password' => 'password']);
        $customer = User::query()->create(['name' => 'Archive Customer', 'email' => 'archive-customer@example.test', 'password' => 'password']);
        $role = Role::query()->firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $admin->roles()->attach($role->id, ['assigned_at' => now()]);
        Document::query()->create([
            'documentable_type' => 'customer', 'documentable_id' => $customer->id,
            'uploaded_by' => $customer->id, 'title' => 'Identity registration file',
            'original_name' => 'identity.pdf', 'storage_disk' => 'local',
            'storage_path' => 'documents/test/identity.pdf', 'mime_type' => 'application/pdf',
            'extension' => 'pdf', 'size_bytes' => 100, 'sha256' => str_repeat('a', 64),
            'category' => 'registration', 'visibility' => 'customer_shared',
        ]);

        $this->actingAs($admin)->get(route('admin.customers.show', $customer))
            ->assertOk()->assertSee('Identity registration file')->assertSee('Customer #'.$customer->id);
    }

    public function test_non_admin_cannot_open_customer_360_profile(): void
    {
        $user = User::query()->create(['name' => 'Regular User', 'email' => 'regular-c360@example.test', 'password' => 'password']);
        $customer = User::query()->create(['name' => 'Customer', 'email' => 'customer2-c360@example.test', 'password' => 'password']);

        $this->actingAs($user)->get(route('admin.customers.show', $customer))->assertForbidden();
    }
}
