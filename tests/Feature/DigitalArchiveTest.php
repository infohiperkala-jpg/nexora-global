<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DigitalArchiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_can_store_private_identity_documents_in_the_archive(): void
    {
        Storage::fake('local');
        Role::query()->firstOrCreate(['slug' => 'buyer'], ['name' => 'Buyer']);
        $response = $this->postJson('/register', [
            'name' => 'Archive Customer',
            'email' => 'archive-'.Str::random(8).'@example.test',
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
            'documents' => [UploadedFile::fake()->create('identity.jpg', 10, 'image/jpeg')],
        ]);

        $response->assertCreated();
        $userId = (int) $response->json('user.id');
        $this->assertDatabaseHas('documents', [
            'documentable_type' => 'customer',
            'documentable_id' => $userId,
            'category' => 'registration',
            'visibility' => 'customer_shared',
        ]);
        $this->assertCount(1, Storage::disk('local')->allFiles('documents/registration'));
    }

    public function test_customer_can_download_only_shared_documents_belonging_to_their_records(): void
    {
        Storage::fake('local');
        $owner = User::query()->create(['name' => 'Document Owner', 'email' => 'owner@example.test', 'password' => 'password']);
        $other = User::query()->create(['name' => 'Other User', 'email' => 'other@example.test', 'password' => 'password']);
        Storage::disk('local')->put('documents/customer-proof.pdf', 'private proof');
        $document = Document::query()->create([
            'documentable_type' => 'customer', 'documentable_id' => $owner->id,
            'uploaded_by' => $owner->id, 'title' => 'Proof', 'original_name' => 'proof.pdf',
            'storage_disk' => 'local', 'storage_path' => 'documents/customer-proof.pdf',
            'mime_type' => 'application/pdf', 'extension' => 'pdf', 'size_bytes' => 13,
            'sha256' => hash('sha256', 'private proof'), 'category' => 'identity',
            'visibility' => 'customer_shared',
        ]);

        $this->actingAs($owner)->get(route('account.documents.download', $document))->assertOk();
        $this->actingAs($other)->get(route('account.documents.download', $document))->assertForbidden();
    }

    public function test_private_documents_are_not_available_through_customer_download_route(): void
    {
        Storage::fake('local');
        $owner = User::query()->create(['name' => 'Private Owner', 'email' => 'private@example.test', 'password' => 'password']);
        Storage::disk('local')->put('documents/private-proof.pdf', 'private proof');
        $document = Document::query()->create([
            'documentable_type' => 'customer', 'documentable_id' => $owner->id,
            'uploaded_by' => $owner->id, 'title' => 'Private proof', 'original_name' => 'private.pdf',
            'storage_disk' => 'local', 'storage_path' => 'documents/private-proof.pdf',
            'mime_type' => 'application/pdf', 'extension' => 'pdf', 'size_bytes' => 13,
            'sha256' => hash('sha256', 'private proof'), 'category' => 'identity',
            'visibility' => 'private',
        ]);

        $this->actingAs($owner)->get(route('account.documents.download', $document))->assertNotFound();
    }
}
