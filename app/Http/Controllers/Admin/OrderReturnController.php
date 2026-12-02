<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderReturnRequest;
use App\Models\RefundAttempt;
use App\Models\Document;
use App\Models\Warehouse;
use App\Services\OrderReturnService;
use App\Services\Payments\RefundAccountingService;
use App\Services\Payments\RefundGatewayRegistry;
use App\Services\Payments\RefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderReturnController extends Controller
{
    public function index(): View
    {
        $returnRequests = OrderReturnRequest::query()->with(['order', 'orderItem.product', 'user', 'reviewer', 'refundAttempts'])->latest()->paginate(25);
        $warehousesByStore = Warehouse::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get()->groupBy('store_id');
        $returnDocuments = Document::query()->where('documentable_type', 'return_request')->whereIn('documentable_id', $returnRequests->getCollection()->pluck('id'))->latest()->get()->groupBy('documentable_id');
        return view('admin.returns.index', compact('returnRequests', 'returnDocuments', 'warehousesByStore'));
    }

    public function review(Request $request, OrderReturnRequest $returnRequest, OrderReturnService $service): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'admin_note' => ['nullable', 'string', 'max:500']]);
        $service->review($returnRequest, (int) $request->user()->id, $data['decision'], $data['admin_note'] ?? null);
        return back()->with('status', 'درخواست مرجوعی بررسی شد. این عملیات بازپرداخت انجام نمی‌دهد.');
    }

    public function received(Request $request, OrderReturnRequest $returnRequest, OrderReturnService $service): RedirectResponse
    {
        $data = $request->validate([
            'admin_note' => ['required', 'string', 'min:5', 'max:500'],
            'inventory_disposition' => ['nullable', 'in:restock,quarantine,scrap'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
        ]);
        $service->confirmItemReceived($returnRequest, (int) $request->user()->id, $data['admin_note'], $data['inventory_disposition'] ?? null, isset($data['warehouse_id']) ? (int) $data['warehouse_id'] : null);
        return back()->with('status', 'دریافت کالای مرجوعی ثبت شد. هیچ بازپرداختی انجام نشده است.');
    }


    public function resolveInventory(Request $request, OrderReturnRequest $returnRequest, OrderReturnService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:restock,scrap'],
            'admin_note' => ['required', 'string', 'min:5', 'max:500'],
        ]);
        $service->resolveQuarantine($returnRequest, (int) $request->user()->id, $data['decision'], $data['admin_note']);
        return back()->with('status', $data['decision'] === 'restock'
            ? 'کالای قرنطینه پس از بازرسی به موجودی قابل‌فروش منتقل شد.'
            : 'کالای قرنطینه اسقاط و از موجودی فیزیکی خارج شد.');
    }

    public function queueRefund(Request $request, OrderReturnRequest $returnRequest, OrderReturnService $service): RedirectResponse
    {
        $data = $request->validate(['admin_note' => ['required', 'string', 'min:5', 'max:500']]);
        $service->queueRefund($returnRequest, (int) $request->user()->id, $data['admin_note']);
        return back()->with('status', 'درخواست به وضعیت در انتظار بازپرداخت منتقل شد. تأیید بازپرداخت از سوی ارائه‌دهنده و بررسی حسابداری همچنان الزامی است.');
    }

    public function initiateRefund(Request $request, OrderReturnRequest $returnRequest, RefundService $service, RefundGatewayRegistry $gateways): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\\d+(?:\\.\\d{1,9})?$/', 'max:25'],
            'idempotency_key' => ['required', 'uuid', 'size:36'],
        ]);
        $refund = $service->initiate($returnRequest, (int) $request->user()->id, $data['amount'], $data['idempotency_key'], $gateways);
        return back()->with('status', 'تلاش بازپرداخت '.$refund->attempt_number.' در وضعیت '.$refund->status.' است. تأیید رویداد ارائه‌دهنده و بررسی حسابداری همچنان الزامی است.');
    }

    public function accountRefund(RefundAttempt $refundAttempt, RefundAccountingService $accounting): RedirectResponse
    {
        $ledger = $accounting->account($refundAttempt);
        return back()->with('status', 'سند حسابداری بازپرداخت '.$ledger->transaction_number.' با موفقیت ثبت شد.');
    }
}
