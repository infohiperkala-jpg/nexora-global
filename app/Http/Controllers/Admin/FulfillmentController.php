<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VendorFulfillment;
use App\Services\VendorFinanceService;
use App\Services\VendorFulfillmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FulfillmentController extends Controller
{
    public function index(): View
    {
        $fulfillments = VendorFulfillment::query()->with(['order', 'store.vendorProfile', 'shippedBy', 'deliveredBy'])->latest()->paginate(25);
        return view('admin.fulfillments.index', compact('fulfillments'));
    }

    public function confirmDelivered(Request $request, VendorFulfillment $fulfillment, VendorFulfillmentService $service, VendorFinanceService $finance): RedirectResponse
    {
        $data = $request->validate(['delivery_note' => ['required', 'string', 'min:5', 'max:500']]);
        $service->confirmDelivered($fulfillment, (int) $request->user()->id, $data['delivery_note'], $finance);

        return back()->with('status', 'Delivery confirmed and the vendor settlement journal was posted.');
    }
}
