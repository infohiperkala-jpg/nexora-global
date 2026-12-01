<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Contracts\AccountingErpConnector;
use App\Models\ErpConnection;
use App\Models\ErpSyncJob;
use Illuminate\Support\Facades\Http;
use Throwable;

class RahkaranConnector implements AccountingErpConnector
{
    public function code(): string { return 'rahkaran'; }

    public function healthCheck(ErpConnection $connection): array
    {
        $settings = $connection->settings ?? [];
        $path = trim((string) ($settings['health_check_path'] ?? ''));
        $base = rtrim((string) $connection->base_url, '/');
        if ($path === '' || str_starts_with($path, 'http') || str_contains($path, '..') || str_contains($path, '?') || str_contains($path, '#')) {
            return ['ok' => false, 'message' => 'Enter the health-check path supplied for this exact Rahkaran installation by its vendor/implementation partner.', 'error_code' => 'rahkaran_endpoint_not_confirmed'];
        }
        if (! filter_var($base, FILTER_VALIDATE_URL) || ! in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return ['ok' => false, 'message' => 'Configure a valid Rahkaran API base URL.', 'error_code' => 'invalid_base_url'];
        }

        try {
            $request = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting();
            $token = (string) data_get($connection->credentials, 'access_token', '');
            if ($token !== '') $request = $request->withToken($token);
            $response = $request->get($base.'/'.ltrim($path, '/'));
            if (! $response->successful()) {
                return ['ok' => false, 'message' => 'Configured Rahkaran health endpoint returned HTTP '.$response->status().'.', 'error_code' => 'http_'.$response->status()];
            }
            return ['ok' => true, 'provider_version' => (string) data_get($response->json(), 'version', 'reachable'), 'message' => 'Configured Rahkaran health endpoint is reachable; this does not certify document-write permissions.'];
        } catch (Throwable) {
            return ['ok' => false, 'message' => 'Could not reach the configured Rahkaran endpoint. Check network, VPN, gateway and credentials.', 'error_code' => 'connection_failed'];
        }
    }

    public function dispatch(ErpSyncJob $job): array
    {
        return [
            'status' => 'requires_review',
            'error_code' => 'rahkaran_contract_required',
            'message' => 'Rahkaran document-write APIs and schemas vary by licensed modules and deployment. Supply the official tenant-specific API/WSDL contract before enabling accounting writes.',
        ];
    }
}
