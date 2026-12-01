<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Models\ErpConnection;
use App\Models\ErpEntityMapping;
use App\Models\ErpSyncJob;
use App\Models\ErpSyncLog;
use App\Models\LedgerTransaction;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ErpIntegrationService
{
    public function __construct(private readonly AccountingErpRegistry $registry) {}

    public function verifyConnection(ErpConnection $connection): array
    {
        $result = $this->registry->resolve($connection->provider_code)->healthCheck($connection);
        $connection->forceFill([
            'status' => $result['ok'] ? 'verified' : 'configured',
            'last_verified_at' => $result['ok'] ? now() : $connection->last_verified_at,
            'last_error_code' => $result['ok'] ? null : ($result['error_code'] ?? 'verification_failed'),
            'last_error_at' => $result['ok'] ? null : now(),
        ])->save();
        return $result;
    }

    public function queueLedgerTransaction(ErpConnection $connection, LedgerTransaction $transaction, ?int $actorId): ErpSyncJob
    {
        if ($connection->status !== 'verified') throw new RuntimeException('Verify the ERP connection before creating export jobs.');

        $transaction->loadMissing('entries.account', 'entries.vendorProfile');
        if ($transaction->entries->count() < 2) throw new RuntimeException('A ledger journal must contain at least two lines.');

        $totals = [];
        $lines = [];
        $missing = [];
        foreach ($transaction->entries as $entry) {
            $currency = strtoupper($entry->currency_code);
            $totals[$currency] ??= ['debit' => '0.000000000', 'credit' => '0.000000000'];
            $totals[$currency]['debit'] = DecimalAmount::add($totals[$currency]['debit'], (string) $entry->debit);
            $totals[$currency]['credit'] = DecimalAmount::add($totals[$currency]['credit'], (string) $entry->credit);
            $accountMap = $this->mapping($connection, 'ledger_account', $entry->account->code);
            $currencyMap = $this->mapping($connection, 'currency', $currency);
            $vendorMap = $entry->vendor_profile_id ? $this->mapping($connection, 'vendor', (string) $entry->vendor_profile_id) : null;
            if (! $accountMap) $missing[] = 'ledger_account:'.$entry->account->code;
            if (! $currencyMap) $missing[] = 'currency:'.$currency;
            if ($entry->vendor_profile_id && ! $vendorMap) $missing[] = 'vendor:'.$entry->vendor_profile_id;
            $lines[] = [
                'account_code' => $entry->account->code,
                'external_account_code' => $accountMap?->external_key,
                'vendor_external_code' => $vendorMap?->external_key,
                'currency' => $currency,
                'external_currency_code' => $currencyMap?->external_key,
                'debit' => (string) $entry->debit,
                'credit' => (string) $entry->credit,
                'memo' => $entry->memo,
            ];
        }

        foreach ($totals as $currency => $total) {
            if (DecimalAmount::compare($total['debit'], $total['credit']) !== 0) {
                throw new RuntimeException('Ledger journal is not balanced for '.$currency.'.');
            }
        }

        $payload = [
            'schema' => 'nexora.accounting-journal.v1',
            'source' => ['type' => $transaction->source_type, 'id' => (string) $transaction->source_id],
            'document' => ['number' => $transaction->transaction_number, 'description' => $transaction->description, 'posted_at' => $transaction->posted_at?->toIso8601String()],
            'lines' => $lines,
            'currency_totals' => $totals,
        ];
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $key = 'ledger:'.$transaction->id.':'.$hash;

        return DB::transaction(function () use ($connection, $transaction, $actorId, $payload, $hash, $key, $missing): ErpSyncJob {
            $job = ErpSyncJob::query()->firstOrCreate(
                ['erp_connection_id' => $connection->id, 'idempotency_key' => $key],
                [
                    'operation' => 'journal_voucher',
                    'entity_type' => 'ledger_transaction',
                    'local_key' => (string) $transaction->id,
                    'payload' => $payload,
                    'payload_sha256' => $hash,
                    'status' => $missing ? 'needs_mapping' : 'queued',
                    'requested_by' => $actorId,
                ],
            );
            ErpSyncLog::query()->create([
                'erp_sync_job_id' => $job->id,
                'event_code' => 'export_job_created',
                'details' => ['mapping_gaps' => array_values(array_unique($missing)), 'payload_sha256' => $hash],
                'created_at' => now(),
            ]);
            return $job;
        });
    }

    public function dispatch(ErpSyncJob $job): ErpSyncJob
    {
        return DB::transaction(function () use ($job): ErpSyncJob {
            $locked = ErpSyncJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['sent', 'processing'], true)) return $locked;
            if ($locked->status === 'needs_mapping') throw new RuntimeException('Complete the external account, currency and vendor mappings first.');
            if ($locked->connection->status !== 'verified') throw new RuntimeException('The ERP connection is not verified.');
            $locked->update(['status' => 'processing', 'attempt_count' => $locked->attempt_count + 1, 'started_at' => now()]);
            $result = $this->registry->resolve($locked->connection->provider_code)->dispatch($locked);
            $status = $result['status'] ?? 'requires_review';
            if (! in_array($status, ['sent', 'failed', 'requires_review'], true)) $status = 'requires_review';
            $locked->update([
                'status' => $status,
                'external_reference' => $result['external_reference'] ?? null,
                'response_summary' => isset($result['response_summary']) ? $result['response_summary'] : null,
                'last_error_code' => $result['error_code'] ?? null,
                'last_error_message' => isset($result['message']) ? Str::limit($result['message'], 490) : null,
                'completed_at' => in_array($status, ['sent', 'failed'], true) ? now() : null,
            ]);
            ErpSyncLog::query()->create([
                'erp_sync_job_id' => $locked->id,
                'event_code' => 'dispatch_'.$status,
                'details' => ['error_code' => $result['error_code'] ?? null, 'message' => $result['message'] ?? null],
                'created_at' => now(),
            ]);
            return $locked->fresh();
        });
    }

    private function mapping(ErpConnection $connection, string $type, string $key): ?ErpEntityMapping
    {
        return $connection->mappings->first(fn (ErpEntityMapping $mapping): bool => $mapping->entity_type === $type && $mapping->local_key === $key)
            ?? ErpEntityMapping::query()->where('erp_connection_id', $connection->id)->where('entity_type', $type)->where('local_key', $key)->first();
    }
}
