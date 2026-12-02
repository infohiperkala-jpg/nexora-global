<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Services\\Inventory\\InventoryReconciliationService;
use Illuminate\\Contracts\\View\\View;
use Illuminate\\Pagination\\LengthAwarePaginator;
use Illuminate\\Http\\Request;

class InventoryReconciliationController extends Controller
{
    public function index(Request $request, InventoryReconciliationService $audit): View
    {
        $report = $audit->audit();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 30;
        $issues = new LengthAwarePaginator(
            $report['items']->forPage($page, $perPage)->values(),
            $report['items']->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.inventory-reconciliation.index', [
            'issues' => $issues,
            'scannedProducts' => $report['scanned_products'],
            'scannedStocks' => $report['scanned_stocks'],
            'criticalCount' => $report['items']->where('severity', 'critical')->count(),
            'highCount' => $report['items']->where('severity', 'high')->count(),
        ]);
    }
}
