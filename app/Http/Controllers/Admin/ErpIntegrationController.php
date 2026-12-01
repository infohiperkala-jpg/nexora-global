<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ErpConnection;
use App\Models\ErpEntityMapping;
use App\Models\ErpSyncJob;
use App\Models\LedgerTransaction;
use App\Services\Erp\ErpIntegrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ErpIntegrationController extends Controller
{
    public function index(): View
    {
        return view('admin.erp.index', [
            'connections' => ErpConnection::query()->with('mappings')->withCount(['jobs as queued_jobs_count' => fn ($q) => $q->whereIn('status', ['queued', 'needs_mapping', 'requires_review'])])->orderBy('provider_code')->get(),
            'jobs' => ErpSyncJob::query()->with('connection')->latest()->limit(40)->get(),
            'transactions' => LedgerTransaction::query()->latest('posted_at')->limit(40)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9_-]*$/', 'unique:erp_connections,code'],
            'provider_code' => ['required', 'in:sepidar,rahkaran'],
            'name' => ['required', 'string', 'max:160'],
            'base_url' => ['nullable', 'url', 'max:1000'],
            'api_version' => ['nullable', 'string', 'max:40'],
            'company_identifier' => ['nullable', 'string', 'max:120'],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:500'],
            'access_token' => ['nullable', 'string', 'max:4000'],
            'health_check_path' => ['nullable', 'string', 'max:190', 'regex:/^[a-zA-Z0-9_\/-]*$/'],
        ]);
        $credentials = array_filter([
            'username' => $data['username'] ?? null,
            'password' => $data['password'] ?? null,
            'access_token' => $data['access_token'] ?? null,
        ], fn ($value) => $value !== null && $value !== '');
        $settings = array_filter(['health_check_path' => $data['health_check_path'] ?? null], fn ($value) => $value !== null && $value !== '');

        ErpConnection::query()->create([
            'code' => $data['code'],
            'provider_code' => $data['provider_code'],
            'name' => $data['name'],
            'base_url' => $data['base_url'] ?? null,
            'api_version' => $data['api_version'] ?? null,
            'company_identifier' => $data['company_identifier'] ?? null,
            'status' => ! empty($data['base_url']) ? 'configured' : 'not_configured',
            'credentials' => $credentials ?: null,
            'settings' => $settings ?: null,
        ]);

        return back()->with('status', 'ERP connection profile saved. Credentials are encrypted; connection remains unverified until health check succeeds.');
    }

    public function update(Request $request, ErpConnection $connection): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'base_url' => ['nullable', 'url', 'max:1000'],
            'api_version' => ['nullable', 'string', 'max:40'],
            'company_identifier' => ['nullable', 'string', 'max:120'],
            'username' => ['nullable', 'string', 'max:190'],
            'password' => ['nullable', 'string', 'max:500'],
            'access_token' => ['nullable', 'string', 'max:4000'],
            'health_check_path' => ['nullable', 'string', 'max:190', 'regex:/^[a-zA-Z0-9_\/-]*$/'],
        ]);
        $credentials = $connection->credentials ?? [];
        foreach (['username', 'password', 'access_token'] as $field) {
            if (isset($data[$field]) && $data[$field] !== '') $credentials[$field] = $data[$field];
        }
        $connection->update([
            'name' => $data['name'],
            'base_url' => $data['base_url'] ?? null,
            'api_version' => $data['api_version'] ?? null,
            'company_identifier' => $data['company_identifier'] ?? null,
            'credentials' => $credentials ?: null,
            'settings' => ['health_check_path' => $data['health_check_path'] ?? null],
            'status' => ! empty($data['base_url']) ? 'configured' : 'not_configured',
            'last_verified_at' => null,
        ]);

        return back()->with('status', 'ERP connection settings updated. Re-run health check before exporting.');
    }

    public function verify(ErpConnection $connection, ErpIntegrationService $service): RedirectResponse
    {
        $result = $service->verifyConnection($connection);
        return back()->with($result['ok'] ? 'status' : 'error', $result['message']);
    }

    public function saveMapping(Request $request, ErpConnection $connection): RedirectResponse
    {
        $data = $request->validate([
            'entity_type' => ['required', 'in:ledger_account,currency,vendor,customer,product,warehouse,tax_code,cost_center'],
            'local_key' => ['required', 'string', 'max:160'],
            'external_key' => ['required', 'string', 'max:190'],
        ]);
        ErpEntityMapping::query()->updateOrCreate(
            ['erp_connection_id' => $connection->id, 'entity_type' => $data['entity_type'], 'local_key' => $data['local_key']],
            ['external_key' => $data['external_key']],
        );
        return back()->with('status', 'ERP entity mapping saved.');
    }

    public function deleteMapping(ErpEntityMapping $mapping): RedirectResponse
    {
        $mapping->delete();
        return back()->with('status', 'ERP mapping removed.');
    }

    public function queueJournal(Request $request, ErpConnection $connection, LedgerTransaction $transaction, ErpIntegrationService $service): RedirectResponse
    {
        $job = $service->queueLedgerTransaction($connection, $transaction, (int) $request->user()->id);
        return back()->with('status', 'Accounting export job #'.$job->id.' is '.$job->status.'. Review mapping gaps before dispatch.');
    }

    public function dispatchJob(ErpSyncJob $job, ErpIntegrationService $service): RedirectResponse
    {
        $job = $service->dispatch($job);
        return back()->with('status', 'ERP job #'.$job->id.' status: '.$job->status.'. '.$job->last_error_message);
    }

    public function download(ErpSyncJob $job): StreamedResponse
    {
        $document = [
            'job_id' => $job->id,
            'connection' => $job->connection->code,
            'operation' => $job->operation,
            'status' => $job->status,
            'payload_sha256' => $job->payload_sha256,
            'payload' => $job->payload,
        ];
        return response()->streamDownload(
            fn () => print(json_encode($document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            'nexora-erp-job-'.$job->id.'.json',
            ['Content-Type' => 'application/json; charset=UTF-8'],
        );
    }
}
