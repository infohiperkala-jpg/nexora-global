<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ErpConnection;
use App\Models\ErpEntityMapping;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Services\Erp\AccountingErpRegistry;
use App\Services\Erp\ErpIntegrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ErpIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registry_contains_sepidar_and_rahkaran_connectors(): void
    {
        $this->assertEqualsCanonicalizing(['sepidar', 'rahkaran'], app(AccountingErpRegistry::class)->codes());
    }

    public function test_sepidar_health_check_uses_documented_generation_version_endpoint(): void
    {
        Http::preventStrayRequests();
        Http::fake(['http://sepidar.test/General/GenerationVersion' => Http::response('112', 200)]);
        $connection = ErpConnection::create([
            'code' => 'sepidar-test', 'provider_code' => 'sepidar', 'name' => 'Sepidar test',
            'base_url' => 'http://sepidar.test', 'status' => 'configured',
        ]);
        $result = app(ErpIntegrationService::class)->verifyConnection($connection);
        $this->assertTrue($result['ok']);
        $this->assertSame('verified', $connection->fresh()->status);
        Http::assertSent(fn ($request) => $request->url() === 'http://sepidar.test/General/GenerationVersion');
    }

    public function test_rahkaran_requires_tenant_specific_health_path_instead_of_guessing_endpoint(): void
    {
        $connection = ErpConnection::create([
            'code' => 'rahkaran-test', 'provider_code' => 'rahkaran', 'name' => 'Rahkaran test',
            'base_url' => 'https://rahkaran.test/api', 'status' => 'configured',
        ]);
        $result = app(ErpIntegrationService::class)->verifyConnection($connection);
        $this->assertFalse($result['ok']);
        $this->assertSame('rahkaran_endpoint_not_confirmed', $result['error_code']);
        $this->assertSame('configured', $connection->fresh()->status);
    }

    public function test_ledger_journal_export_is_balanced_hashed_and_idempotent(): void
    {
        [$connection, $transaction] = $this->createMappedJournal();
        $service = app(ErpIntegrationService::class);
        $first = $service->queueLedgerTransaction($connection, $transaction, null);
        $second = $service->queueLedgerTransaction($connection, $transaction, null);
        $this->assertSame('queued', $first->status);
        $this->assertSame($first->id, $second->id);
        $this->assertSame(hash('sha256', json_encode($first->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), $first->payload_sha256);
        $this->assertDatabaseCount('erp_sync_jobs', 1);
    }

    public function test_missing_external_mappings_block_erp_export(): void
    {
        $connection = ErpConnection::create([
            'code' => 'sepidar-unmapped', 'provider_code' => 'sepidar', 'name' => 'Unmapped',
            'base_url' => 'http://sepidar.test', 'status' => 'verified',
        ]);
        $transaction = $this->createJournal();
        $job = app(ErpIntegrationService::class)->queueLedgerTransaction($connection, $transaction, null);
        $this->assertSame('needs_mapping', $job->status);
        $this->assertNull($job->payload['lines'][0]['external_account_code']);
    }

    public function test_dispatch_never_claims_a_journal_was_posted_without_a_verified_vendor_contract(): void
    {
        [$connection, $transaction] = $this->createMappedJournal();
        $service = app(ErpIntegrationService::class);
        $job = $service->queueLedgerTransaction($connection, $transaction, null);
        $result = $service->dispatch($job);
        $this->assertSame('requires_review', $result->status);
        $this->assertNotSame('sent', $result->status);
        $this->assertSame('sepidar_document_contract_required', $result->last_error_code);
    }

    public function test_erp_connection_credentials_are_encrypted_at_rest(): void
    {
        $connection = ErpConnection::create([
            'code' => 'secret-test', 'provider_code' => 'sepidar', 'name' => 'Secret test',
            'base_url' => 'http://sepidar.test', 'status' => 'configured',
            'credentials' => ['username' => 'integration-user', 'password' => 'never-store-plain'],
        ]);
        $stored = DB::table('erp_connections')->where('id', $connection->id)->value('credentials');
        $this->assertStringNotContainsString('never-store-plain', $stored);
        $this->assertSame('never-store-plain', $connection->fresh()->credentials['password']);
    }

    private function createMappedJournal(): array
    {
        $connection = ErpConnection::create([
            'code' => 'sepidar-mapped', 'provider_code' => 'sepidar', 'name' => 'Mapped Sepidar',
            'base_url' => 'http://sepidar.test', 'status' => 'verified',
        ]);
        foreach (['PAYMENT_CLEARING', 'CUSTOMER_ORDER_LIABILITY'] as $code) {
            ErpEntityMapping::create([
                'erp_connection_id' => $connection->id, 'entity_type' => 'ledger_account',
                'local_key' => $code, 'external_key' => 'ERP-'.$code,
            ]);
        }
        ErpEntityMapping::create([
            'erp_connection_id' => $connection->id, 'entity_type' => 'currency',
            'local_key' => 'USD', 'external_key' => 'USD',
        ]);
        return [$connection, $this->createJournal()];
    }

    private function createJournal(): LedgerTransaction
    {
        $debit = LedgerAccount::query()->where('code', 'PAYMENT_CLEARING')->firstOrFail();
        $credit = LedgerAccount::query()->where('code', 'CUSTOMER_ORDER_LIABILITY')->firstOrFail();
        $transaction = LedgerTransaction::create([
            'transaction_number' => 'ERP-'.Str::upper(Str::random(12)),
            'source_type' => 'erp_test', 'source_id' => random_int(1, 2000000000),
            'description' => 'ERP export integration test', 'posted_at' => now(),
        ]);
        LedgerEntry::create([
            'ledger_transaction_id' => $transaction->id, 'ledger_account_id' => $debit->id,
            'currency_code' => 'USD', 'debit' => '100.000000000', 'credit' => '0.000000000',
        ]);
        LedgerEntry::create([
            'ledger_transaction_id' => $transaction->id, 'ledger_account_id' => $credit->id,
            'currency_code' => 'USD', 'debit' => '0.000000000', 'credit' => '100.000000000',
        ]);
        return $transaction;
    }
}
