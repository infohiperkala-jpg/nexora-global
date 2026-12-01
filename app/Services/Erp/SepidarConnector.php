<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Contracts\AccountingErpConnector;
use App\Models\ErpConnection;
use App\Models\ErpSyncJob;
use Illuminate\Support\Facades\Http;
use Throwable;

class SepidarConnector implements AccountingErpConnector
{
    public function code(): string { return 'sepidar'; }

    public function healthCheck(ErpConnection $connection): array
    {
        $base = rtrim((string) $connection->base_url, '/');
        if (! $this->validBaseUrl($base)) {
            return ['ok' => false, 'message' => 'Configure a valid Sepidar API base URL first.', 'error_code' => 'invalid_base_url'];
        }

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting()
                ->get($base.'/General/GenerationVersion');
            if (! $response->successful()) {
                return ['ok' => false, 'message' => 'Sepidar API health endpoint returned HTTP '.$response->status().'.', 'error_code' => 'http_'.$response->status()];
            }
            $body = $response->json();
            $version = is_scalar($body) ? (string) $body : (string) data_get($body, 'GenerationVersion', data_get($body, 'generationVersion', 'reachable'));
            return ['ok' => true, 'provider_version' => mb_substr($version, 0, 40), 'message' => 'Sepidar documented GenerationVersion endpoint is reachable.'];
        } catch (Throwable) {
            return ['ok' => false, 'message' => 'Could not reach the configured Sepidar API host. Check VPN, firewall and service availability.', 'error_code' => 'connection_failed'];
        }
    }

    public function dispatch(ErpSyncJob $job): array
    {
        return [
            'status' => 'requires_review',
            'error_code' => 'sepidar_document_contract_required',
            'message' => 'The official public API documents invoices, customers, items and receipts, but this journal-voucher payload has no verified endpoint mapping. Obtain the licensed version-specific accounting-document contract before enabling writes.',
        ];
    }

    private function validBaseUrl(string $url): bool
    {
        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) return false;
        $parts = parse_url($url);
        return in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['query']) && ! isset($parts['fragment']);
    }
}
