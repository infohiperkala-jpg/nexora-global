<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\VendorFulfillment;
use App\Services\VendorFulfillmentService;
use App\Services\Inventory\WarehouseOrderAllocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FulfillmentController extends Controller
{
    public function index(Request $request): View
    {
        $vendor = $request->user()->vendorProfile;
        abort_unless($vendor && $vendor->verification_status === 'approved', 403);
        $fulfillments = VendorFulfillment::query()
            ->whereHas('store', fn ($query) => $query->where('vendor_profile_id', $vendor->id))
            ->with(['order.items.warehouseAllocations.warehouse', 'store'])
            ->latest()
            ->paginate(20);

        return view('vendor.fulfillments.index', compact('fulfillments'));
    }

    public function ship(Request $request, VendorFulfillment $fulfillment, VendorFulfillmentService $service, WarehouseOrderAllocationService $warehouseAllocation): RedirectResponse
    {
        $vendor = $request->user()->vendorProfile;
        abort_unless($vendor && $vendor->verification_status === 'approved', 403);
        $data = $request->validate([
            'carrier_name' => ['required', 'string', 'max:120'],
            'tracking_code' => ['required', 'string', 'max:190'],
            'shipment_note' => ['nullable', 'string', 'max:500'],
        ]);
        $service->markShipped($fulfillment, $vendor, (int) $request->user()->id, $data['carrier_name'], $data['tracking_code'], $data['shipment_note'] ?? null, $warehouseAllocation);

        return back()->with('status', 'Shipment details saved. Delivery and seller settlement still require administrator confirmation.');
    }
}
