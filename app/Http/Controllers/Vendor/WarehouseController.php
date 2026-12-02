<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\InventoryAdjustmentRequest;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockMovement;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferLine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class WarehouseController extends Controller
{
    public function index(Request $request): View
    {
        $store = $this->approvedStore($request);
        return view('vendor.inventory.warehouses', [
            'store' => $store,
            'warehouses' => Warehouse::query()->where('store_id', $store->id)->with('stocks.product', 'stocks.variant')->withCount('stocks')->orderByDesc('is_default')->orderBy('name')->get(),
            'products' => $store->products()->with('variants')->orderBy('name')->limit(200)->get(),
            'transfers' => WarehouseTransfer::query()->where('store_id', $store->id)->with('source', 'destination', 'lines.product', 'lines.variant')->latest()->limit(50)->get(),
            'adjustmentRequests' => InventoryAdjustmentRequest::query()->where('store_id', $store->id)->with('warehouse', 'product', 'variant', 'requester', 'reviewer')->latest()->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('warehouses', 'code')->where('store_id', $store->id)],
            'name' => ['required', 'string', 'max:160'],
            'country_code' => ['nullable', 'string', 'size:2'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['required', 'timezone', 'max:64'],
            'is_default' => ['nullable', 'boolean'],
        ]);
        DB::transaction(function () use ($store, $data): void {
            \App\Models\Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
            if (! empty($data['is_default'])) {
                Warehouse::query()->where('store_id', $store->id)->update(['is_default' => false]);
            }
            $hasWarehouse = Warehouse::query()->where('store_id', $store->id)->exists();
            Warehouse::query()->create([
                ...$data,
                'store_id' => $store->id,
                'code' => strtoupper(trim($data['code'])),
                'is_default' => ! $hasWarehouse || ! empty($data['is_default']),
                'is_active' => true,
            ]);
        });
        return back()->with('status', 'Warehouse created.');
    }

    public function setStock(Request $request): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where(fn ($query) => $query->where('store_id', $store->id)->where('is_active', true))],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('store_id', $store->id)],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:0'],
            'note' => ['required', 'string', 'max:255'],
        ]);
        DB::transaction(function () use ($request, $data): void {
            $product = Product::query()->whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            $variant = null;
            if (! empty($data['product_variant_id'])) {
                $variant = ProductVariant::query()->where('product_id', $product->id)->whereKey($data['product_variant_id'])->lockForUpdate()->firstOrFail();
            } elseif ($product->variants()->exists()) {
                throw ValidationException::withMessages(['product_variant_id' => 'Select a variant for this product.']);
            }
            $globalQuantity = $variant ? (int) $variant->stock_quantity : (int) $product->stock_quantity;
            $stockKey = $variant ? 'variant:'.$variant->id : 'product:'.$product->id;
            $warehouse = Warehouse::query()->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();
            $row = WarehouseStock::query()->where('warehouse_id', $warehouse->id)->where('stock_key', $stockKey)->lockForUpdate()->first();
            $before = (int) ($row?->quantity ?? 0);
            $otherAvailable = (int) WarehouseStock::query()->where('stock_key', $stockKey)->where('warehouse_id', '<>', $warehouse->id)->selectRaw('COALESCE(SUM(quantity - reserved_quantity - quarantined_quantity), 0) as available')->value('available');
            $newAvailable = (int) $data['quantity'] - (int) ($row?->reserved_quantity ?? 0) - (int) ($row?->quarantined_quantity ?? 0);
            if ($otherAvailable + $newAvailable > $globalQuantity) {
                throw ValidationException::withMessages(['quantity' => 'Warehouse allocation cannot exceed the product or variant total stock.']);
            }
            $row ??= new WarehouseStock(['warehouse_id' => $warehouse->id, 'product_id' => $product->id, 'product_variant_id' => $variant?->id, 'stock_key' => $stockKey]);
            if ((int) $data['quantity'] < ((int) ($row?->reserved_quantity ?? 0) + (int) ($row?->quarantined_quantity ?? 0))) {
                throw ValidationException::withMessages(['quantity' => 'Warehouse on-hand quantity cannot be lower than its reserved quantity.']);
            }
            $row->quantity = (int) $data['quantity'];
            $row->save();
            $change = $row->quantity - $before;
            if ($change !== 0) {
                WarehouseStockMovement::query()->create([
                    'warehouse_id' => $warehouse->id, 'product_id' => $product->id,
                    'product_variant_id' => $variant?->id, 'movement_type' => 'allocation_adjustment',
                    'quantity_change' => $change, 'reserved_change' => 0, 'quarantine_change' => 0,
                    'quantity_before' => $before, 'quantity_after' => $row->quantity,
                    'reserved_before' => (int) $row->reserved_quantity, 'reserved_after' => (int) $row->reserved_quantity,
                    'quarantine_before' => (int) $row->quarantined_quantity, 'quarantine_after' => (int) $row->quarantined_quantity,
                    'actor_user_id' => $request->user()->id, 'note' => $data['note'],
                ]);
            }
        }, 3);
        return back()->with('status', 'Warehouse stock allocation saved.');
    }

    public function requestStockAdjustment(Request $request): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where(fn ($query) => $query->where('store_id', $store->id)->where('is_active', true))],
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('store_id', $store->id)],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'requested_quantity' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:10', 'max:3000'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);

        $product = Product::query()->where('store_id', $store->id)->findOrFail($data['product_id']);
        if (! $product->track_inventory) {
            throw ValidationException::withMessages(['product_id' => 'Inventory is not tracked for this product.']);
        }
        $variant = null;
        if (! empty($data['product_variant_id'])) {
            $variant = ProductVariant::query()->where('product_id', $product->id)->findOrFail($data['product_variant_id']);
        } elseif ($product->variants()->exists()) {
            throw ValidationException::withMessages(['product_variant_id' => 'Select a variant for this product.']);
        }

        $stockKey = $variant ? 'variant:'.$variant->id : 'product:'.$product->id;
        $stock = WarehouseStock::query()
            ->where('warehouse_id', $data['warehouse_id'])
            ->where('product_id', $product->id)
            ->where('stock_key', $stockKey)
            ->firstOrFail();
        $target = (int) $data['requested_quantity'];
        if ($target === (int) $stock->quantity) {
            throw ValidationException::withMessages(['requested_quantity' => 'The requested quantity must differ from the current warehouse quantity.']);
        }
        if ($target < (int) $stock->reserved_quantity + (int) $stock->quarantined_quantity) {
            throw ValidationException::withMessages(['requested_quantity' => 'Requested quantity cannot be lower than reserved plus quarantined stock.']);
        }
        $pending = InventoryAdjustmentRequest::query()
            ->where('warehouse_id', $stock->warehouse_id)
            ->where('product_id', $product->id)
            ->where('product_variant_id', $variant?->id)
            ->where('status', 'pending')
            ->exists();
        if ($pending) {
            throw ValidationException::withMessages(['request' => 'A pending adjustment already exists for this warehouse item.']);
        }

        $evidencePath = $request->file('evidence')?->store('inventory-adjustments', 'local');
        try {
            InventoryAdjustmentRequest::query()->create([
                'store_id' => $store->id,
                'warehouse_id' => $stock->warehouse_id,
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'expected_quantity' => (int) $stock->quantity,
                'requested_quantity' => $target,
                'reason' => $data['reason'],
                'evidence_path' => $evidencePath,
                'status' => 'pending',
                'requested_by' => $request->user()->id,
            ]);
        } catch (\Throwable $exception) {
            if ($evidencePath) {
                Storage::disk('local')->delete($evidencePath);
            }
            throw $exception;
        }

        return back()->with('status', 'Adjustment request submitted for administrator approval. Stock has not changed.');
    }

    public function createTransfer(Request $request): RedirectResponse
    {
        $store = $this->approvedStore($request);
        $data = $request->validate([
            'source_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('store_id', $store->id)],
            'destination_warehouse_id' => ['required', 'integer', 'different:source_warehouse_id', Rule::exists('warehouses', 'id')->where('store_id', $store->id)],
            'reference' => ['required', 'string', 'max:50', Rule::unique('warehouse_transfers', 'reference')->where('store_id', $store->id)],
            'note' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('store_id', $store->id)],
            'lines.*.product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'lines.*.quantity' => ['required', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($request, $store, $data): void {
            $transfer = WarehouseTransfer::query()->create([
                'store_id' => $store->id,
                'source_warehouse_id' => $data['source_warehouse_id'],
                'destination_warehouse_id' => $data['destination_warehouse_id'],
                'reference' => strtoupper(trim($data['reference'])),
                'status' => 'draft', 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
            ]);
            $seenStockKeys = [];
            foreach ($data['lines'] as $line) {
                $product = Product::query()->where('store_id', $store->id)->findOrFail($line['product_id']);
                $variant = null;
                if (! empty($line['product_variant_id'])) {
                    $variant = $product->variants()->whereKey($line['product_variant_id'])->firstOrFail();
                } elseif ($product->variants()->exists()) {
                    throw ValidationException::withMessages(['lines' => 'A product variant must be selected for '.$product->name.'.']);
                }
                $stockKey = $variant ? 'variant:'.$variant->id : 'product:'.$product->id;
                if (isset($seenStockKeys[$stockKey])) {
                    throw ValidationException::withMessages(['lines' => 'Each product or variant may appear only once in a transfer.']);
                }
                $seenStockKeys[$stockKey] = true;
                $transfer->lines()->create([
                    'product_id' => $product->id, 'product_variant_id' => $variant?->id,
                    'stock_key' => $stockKey, 'quantity' => (int) $line['quantity'],
                ]);
            }
        });
        return back()->with('status', 'Transfer draft created. Dispatch it after checking the quantities.');
    }

    public function dispatch(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        $this->assertOwnsTransfer($request, $transfer);
        DB::transaction(function () use ($request, $transfer): void {
            $locked = WarehouseTransfer::query()->whereKey($transfer->id)->lockForUpdate()->with('lines')->firstOrFail();
            if ($locked->status !== 'draft' || $locked->lines->isEmpty()) {
                throw ValidationException::withMessages(['transfer' => 'Only a non-empty draft transfer can be dispatched.']);
            }
            Warehouse::query()->whereKey($locked->source_warehouse_id)->lockForUpdate()->firstOrFail();
            foreach ($locked->lines as $line) {
                $stock = WarehouseStock::query()->where('warehouse_id', $locked->source_warehouse_id)->where('stock_key', $line->stock_key)->lockForUpdate()->first();
                $before = (int) ($stock?->quantity ?? 0);
                $reserved = (int) ($stock?->reserved_quantity ?? 0);
                $quarantined = (int) ($stock?->quarantined_quantity ?? 0);
                if (($before - $reserved - $quarantined) < $line->quantity) {
                    throw ValidationException::withMessages(['transfer' => 'Insufficient source warehouse stock for '.$line->stock_key.'.']);
                }
                $stock->quantity = $before - $line->quantity;
                $stock->save();
                WarehouseStockMovement::query()->create([
                    'warehouse_id' => $locked->source_warehouse_id, 'product_id' => $line->product_id,
                    'product_variant_id' => $line->product_variant_id, 'transfer_id' => $locked->id,
                    'movement_type' => 'transfer_out', 'quantity_change' => -$line->quantity, 'reserved_change' => 0, 'quarantine_change' => 0,
                    'quantity_before' => $before, 'quantity_after' => $stock->quantity,
                    'reserved_before' => $reserved, 'reserved_after' => $reserved,
                    'quarantine_before' => $quarantined, 'quarantine_after' => $quarantined,
                    'actor_user_id' => $request->user()->id, 'note' => 'Transfer '.$locked->reference.' dispatched.',
                ]);
            }
            $locked->update(['status' => 'in_transit', 'dispatched_by' => $request->user()->id, 'dispatched_at' => now()]);
        }, 3);
        return back()->with('status', 'Transfer dispatched. Stock is now in transit.');
    }

    public function receive(Request $request, WarehouseTransfer $transfer): RedirectResponse
    {
        $this->assertOwnsTransfer($request, $transfer);
        DB::transaction(function () use ($request, $transfer): void {
            $locked = WarehouseTransfer::query()->whereKey($transfer->id)->lockForUpdate()->with('lines')->firstOrFail();
            if ($locked->status !== 'in_transit' || $locked->lines->isEmpty()) {
                throw ValidationException::withMessages(['transfer' => 'Only an in-transit transfer can be received.']);
            }
            Warehouse::query()->whereKey($locked->destination_warehouse_id)->lockForUpdate()->firstOrFail();
            foreach ($locked->lines as $line) {
                $stock = WarehouseStock::query()->where('warehouse_id', $locked->destination_warehouse_id)->where('stock_key', $line->stock_key)->lockForUpdate()->first();
                if (! $stock) {
                    $stock = WarehouseStock::query()->create([
                        'warehouse_id' => $locked->destination_warehouse_id, 'product_id' => $line->product_id,
                        'product_variant_id' => $line->product_variant_id, 'stock_key' => $line->stock_key, 'quantity' => 0,
                    ]);
                    $stock = WarehouseStock::query()->whereKey($stock->id)->lockForUpdate()->firstOrFail();
                }
                $before = (int) $stock->quantity;
                $stock->quantity = $before + $line->quantity;
                $stock->save();
                WarehouseStockMovement::query()->create([
                    'warehouse_id' => $locked->destination_warehouse_id, 'product_id' => $line->product_id,
                    'product_variant_id' => $line->product_variant_id, 'transfer_id' => $locked->id,
                    'movement_type' => 'transfer_in', 'quantity_change' => $line->quantity, 'reserved_change' => 0, 'quarantine_change' => 0,
                    'quantity_before' => $before, 'quantity_after' => $stock->quantity,
                    'reserved_before' => (int) $stock->reserved_quantity, 'reserved_after' => (int) $stock->reserved_quantity,
                    'quarantine_before' => (int) $stock->quarantined_quantity, 'quarantine_after' => (int) $stock->quarantined_quantity,
                    'actor_user_id' => $request->user()->id, 'note' => 'Transfer '.$locked->reference.' received.',
                ]);
            }
            $locked->update(['status' => 'received', 'received_by' => $request->user()->id, 'received_at' => now()]);
        }, 3);
        return back()->with('status', 'Transfer received and destination stock updated.');
    }

    private function approvedStore(Request $request)
    {
        $profile = $request->user()->vendorProfile;
        abort_unless($profile && $profile->verification_status === 'approved', 403);
        $store = $profile->stores()->where('status', 'active')->first();
        abort_unless($store, 403);
        return $store;
    }

    private function assertOwnsTransfer(Request $request, WarehouseTransfer $transfer): void
    {
        $store = $this->approvedStore($request);
        abort_unless((int) $transfer->store_id === (int) $store->id, 404);
    }
}
