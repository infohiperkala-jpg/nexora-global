<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Contracts\AccountingErpConnector;
use RuntimeException;

class AccountingErpRegistry
{
    /** @var array<string, AccountingErpConnector> */
    private array $connectors = [];

    public function __construct()
    {
        $this->register(new SepidarConnector());
        $this->register(new RahkaranConnector());
    }

    public function register(AccountingErpConnector $connector): void
    {
        $this->connectors[$connector->code()] = $connector;
    }

    public function resolve(string $code): AccountingErpConnector
    {
        return $this->connectors[$code] ?? throw new RuntimeException('ERP connector is not registered: '.$code);
    }

    /** @return list<string> */
    public function codes(): array { return array_keys($this->connectors); }
}
