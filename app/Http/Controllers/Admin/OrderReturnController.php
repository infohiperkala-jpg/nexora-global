<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\OrderReturnRequest;
use App\\Services\\OrderReturnService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\View\\View;

class OrderReturnController extends Controller
{
    public function index(): View
    {
        $returnRequests = OrderReturnRequest::query()->with(['order', 'orderItem', 'user', 'reviewer'])->latest()->paginate(25);
        return view('admin.returns.index', compact('returnRequests'));
    }

    public function review(Request $request, OrderReturnRequest $returnRequest, OrderReturnService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);
        $service->review($returnRequest, (int) $request->user()->id, $data['decision'], $data['admin_note'] ?? null);
        return back()->with('status', 'Return request reviewed. This does not issue a refund.');
    }

    public function received(Request $request, OrderReturnRequest $returnRequest, OrderReturnService $service): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['required', 'string', 'min:5', 'max:500']]);
        $service->confirmItemReceived($returnRequest, (int) $request->user()->id, $data['admin_note']);
        return back()->with('status', 'Returned item marked received. No refund has been issued.');
    }

    public function queueRefund(Request $request, OrderReturnRequest $returnRequest, OrderReturnService $service): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['required', 'string', 'min:5', 'max:500']]);
        $service->queueRefund($returnRequest, (int) $request->user()->id, $data['admin_note']);
        return back()->with('status', 'Request moved to refund pending. A verified provider refund is still required.');
    }
}
