<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\Document;
use App\Models\DocumentFolder;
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


    public function test_customer_binder_supports_nested_folders_and_rejects_cross_customer_parent(): void
    {
        $admin = User::query()->create(['name' => 'Folder Admin', 'email' => 'folder-admin@example.test', 'password' => 'password']);
        $customer = User::query()->create(['name' => 'Folder Customer', 'email' => 'folder-customer@example.test', 'password' => 'password']);
        $other = User::query()->create(['name' => 'Other Customer', 'email' => 'folder-other@example.test', 'password' => 'password']);
        $role = Role::query()->firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']);
        $admin->roles()->attach($role->id, ['assigned_at' => now()]);
        $parent = DocumentFolder::query()->create(['owner_user_id' => $customer->id, 'created_by' => $admin->id, 'name' => 'Identity', 'access_scope' => 'private']);
        $foreign = DocumentFolder::query()->create(['owner_user_id' => $other->id, 'created_by' => $admin->id, 'name' => 'Other private folder', 'access_scope' => 'private']);

        $this->actingAs($admin)->post(route('admin.customers.folders.store', $customer), [
            'name' => 'Passport scans', 'parent_id' => $parent->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('document_folders', ['owner_user_id' => $customer->id, 'parent_id' => $parent->id, 'name' => 'Passport scans']);

        $this->actingAs($admin)->post(route('admin.customers.folders.store', $customer), [
            'name' => 'Invalid folder', 'parent_id' => $foreign->id,
        ])->assertStatus(422);
    }

    public function test_browser_registration_page_is_available(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('Registration / identity documents');
    }

    public function test_non_admin_cannot_open_customer_360_profile(): void
    {
        $user = User::query()->create(['name' => 'Regular User', 'email' => 'regular-c360@example.test', 'password' => 'password']);
        $customer = User::query()->create(['name' => 'Customer', 'email' => 'customer2-c360@example.test', 'password' => 'password']);

        $this->actingAs($user)->get(route('admin.customers.show', $customer))->assertForbidden();
    }
}
