<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\ErpConnection;
use App\Models\ErpSyncJob;

interface AccountingErpConnector
{
    public function code(): string;

    /** @return array{ok:bool, provider_version?:string, message:string, error_code?:string} */
    public function healthCheck(ErpConnection $connection): array;

    /** @return array{status:string, external_reference?:string, response_summary?:array, error_code?:string, message?:string} */
    public function dispatch(ErpSyncJob $job): array;
}
