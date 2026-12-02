<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryAdjustmentRequest;
use App\Services\Inventory\InventoryAdjustmentApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class InventoryAdjustmentController extends Controller
{
    public function index(): View
    {
        $requests = InventoryAdjustmentRequest::query()
            ->with('store', 'warehouse', 'product', 'variant', 'requester', 'reviewer', 'accountingJournal')
            ->latest()
            ->paginate(25);

        return view('admin.inventory-adjustments.index', compact('requests'));
    }

    public function approve(Request $request, InventoryAdjustmentRequest $adjustment, InventoryAdjustmentApprovalService $service): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:3000']]);
        $service->approve($adjustment, (int) $request->user()->id, $data['review_note'] ?? null);

        return back()->with('status', 'Adjustment approved and posted to both inventory ledgers.');
    }

    public function reject(Request $request, InventoryAdjustmentRequest $adjustment, InventoryAdjustmentApprovalService $service): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'min:5', 'max:3000']]);
        $service->reject($adjustment, (int) $request->user()->id, $data['review_note']);

        return back()->with('status', 'Adjustment request rejected. No stock was changed.');
    }

    public function downloadEvidence(InventoryAdjustmentRequest $adjustment)
    {
        abort_unless($adjustment->evidence_path && Storage::disk('local')->exists($adjustment->evidence_path), 404);

        return Storage::disk('local')->download($adjustment->evidence_path);
    }
}
