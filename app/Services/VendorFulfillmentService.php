<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LedgerAccount;
use App\Models\LedgerTransaction;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\VendorFulfillment;
use App\Models\VendorProfile;
use App\Services\Inventory\WarehouseOrderAllocationService;
use App\Services\OrderWorkflowAdapter;
use App\Services\FulfillmentWorkflowAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class VendorFulfillmentService
{
    public function createForPaidOrder(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'paid' || ! $locked->paymentAttempts()->where('status', 'succeeded')->where('amount', $locked->grand_total)->where('currency_code', $locked->currency_code)->exists()) {
                throw ValidationException::withMessages(['order' => 'Fulfillment can only be opened for a paid order.']);
            }

            if ($locked->items()->whereNull('store_id')->exists()) {
                throw ValidationException::withMessages(['order' => 'Every order line must belong to a store before fulfillment can open.']);
            }

            $storeIds = $locked->items()->distinct()->pluck('store_id');
            foreach ($storeIds as $storeId) {
                $fulfillment = VendorFulfillment::query()->firstOrCreate(
                    ['order_id' => $locked->id, 'store_id' => $storeId],
                    ['status' => 'awaiting_shipment'],
                );
                DB::afterCommit(fn () => app(FulfillmentWorkflowAdapter::class)->sync($fulfillment->id, null, 'Seller fulfillment opened after verified payment.'));
            }
        }, 3);
    }

    public function markShipped(VendorFulfillment $fulfillment, VendorProfile $vendor, int $actorId, string $carrier, string $tracking, ?string $note, ?WarehouseOrderAllocationService $warehouseAllocation = null): void
    {
        $warehouseAllocation ??= app(WarehouseOrderAllocationService::class);
        DB::transaction(function () use ($fulfillment, $vendor, $actorId, $carrier, $tracking, $note, $warehouseAllocation): void {
            $locked = VendorFulfillment::query()->whereKey($fulfillment->id)->lockForUpdate()->firstOrFail();
            $store = $locked->store()->firstOrFail();
            abort_unless((int) $store->vendor_profile_id === (int) $vendor->id, 404);
            $order = $locked->order()->lockForUpdate()->firstOrFail();

            if ($order->status !== 'paid' || ! $order->paymentAttempts()->where('status', 'succeeded')->where('amount', $order->grand_total)->where('currency_code', $order->currency_code)->exists() || $locked->status !== 'awaiting_shipment') {
                throw ValidationException::withMessages(['fulfillment' => 'This fulfillment is not ready to be shipped.']);
            }

            $warehouseAllocation->shipForFulfillment((int) $order->id, (int) $store->id, $actorId);
            $locked->update([
                'status' => 'shipped',
                'carrier_name' => $carrier,
                'tracking_code' => $tracking,
                'shipment_note' => $note,
                'shipped_by' => $actorId,
                'shipped_at' => now(),
            ]);
            DB::afterCommit(fn () => app(FulfillmentWorkflowAdapter::class)->sync($locked->id, $actorId, $note ?? 'Seller marked shipment as shipped.'));
        }, 3);
    }

    public function confirmDelivered(VendorFulfillment $fulfillment, int $adminId, string $note, VendorFinanceService $finance): void
    {
        DB::transaction(function () use ($fulfillment, $adminId, $note, $finance): void {
            $locked = VendorFulfillment::query()->whereKey($fulfillment->id)->lockForUpdate()->firstOrFail();
            $order = $locked->order()->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'shipped' || $order->status !== 'paid' ||
                ! $order->paymentAttempts()->where('status', 'succeeded')->where('amount', $order->grand_total)->where('currency_code', $order->currency_code)->exists()) {
                throw ValidationException::withMessages(['fulfillment' => 'Only a shipped fulfillment on a paid order can be confirmed.']);
            }

            $store = $locked->store()->firstOrFail();
            $vendor = VendorProfile::query()->whereKey($store->vendor_profile_id)->lockForUpdate()->firstOrFail();
            $items = $order->items()->where('store_id', $store->id)->get();
            if ($items->isEmpty()) {
                throw RuntimeException('No order lines were found for this store.');
            }

            $currency = strtoupper($order->currency_code);
            $grossMinor = 0;
            $commissionMinor = 0;
            $orderGrossMinor = $this->toMinor((string) $order->grand_total);
            $bps = $finance->commissionBasisPoints($vendor);
            foreach ($items as $item) {
                if ($item->currency_code !== $currency) {
                    throw RuntimeException('Order line currency does not match the order currency.');
                }
                $lineMinor = $this->toMinor((string) $item->line_total);
                $lineCommission = $this->commissionMinor($lineMinor, $bps);
                $grossMinor += $lineMinor;
                $commissionMinor += $lineCommission;
            }
            $allOrderLinesMinor = 0;
            foreach ($order->items as $orderItem) {
                $allOrderLinesMinor += $this->toMinor((string) $orderItem->line_total);
            }
            if ($allOrderLinesMinor !== $orderGrossMinor) {
                throw new RuntimeException('Shipping and tax must be allocated to seller fulfillment before settlement.');
            }

            $vendorNetMinor = $grossMinor - $commissionMinor;
            if ($grossMinor <= 0 || $vendorNetMinor < 0) {
                throw RuntimeException('Fulfillment settlement amounts are invalid.');
            }

            $sourceType = VendorFulfillment::class;
            if (LedgerTransaction::query()->where('source_type', $sourceType)->where('source_id', $locked->id)->exists()) {
                throw RuntimeException('This fulfillment has already been settled.');
            }

            $customerLiability = LedgerAccount::query()->where('code', 'CUSTOMER_ORDER_LIABILITY')->where('is_active', true)->firstOrFail();
            $vendorPayable = LedgerAccount::query()->where('code', 'VENDOR_PAYABLE')->where('is_active', true)->firstOrFail();
            $commissionRevenue = LedgerAccount::query()->where('code', 'PLATFORM_COMMISSION_REVENUE')->where('is_active', true)->firstOrFail();

            $ledger = LedgerTransaction::query()->create([
                'transaction_number' => 'LGR-'.strtoupper(Str::random(14)),
                'source_type' => $sourceType,
                'source_id' => $locked->id,
                'description' => 'Delivered order '.$order->order_number.' / store '.$store->id.' settlement',
                'posted_at' => now(),
            ]);

            $ledger->entries()->createMany([
                [
                    'ledger_account_id' => $customerLiability->id,
                    'vendor_profile_id' => null,
                    'currency_code' => $currency,
                    'debit' => $this->fromMinor($grossMinor),
                    'credit' => '0.000000000',
                    'memo' => 'Release customer order liability on confirmed delivery',
                ],
                [
                    'ledger_account_id' => $vendorPayable->id,
                    'vendor_profile_id' => $vendor->id,
                    'currency_code' => $currency,
                    'debit' => '0.000000000',
                    'credit' => $this->fromMinor($vendorNetMinor),
                    'memo' => 'Vendor net proceeds after platform commission',
                ],
                [
                    'ledger_account_id' => $commissionRevenue->id,
                    'vendor_profile_id' => $vendor->id,
                    'currency_code' => $currency,
                    'debit' => '0.000000000',
                    'credit' => $this->fromMinor($commissionMinor),
                    'memo' => 'Platform commission at '.$bps.' basis points',
                ],
            ]);

            $locked->update([
                'status' => 'delivered',
                'delivery_note' => $note,
                'delivered_by' => $adminId,
                'delivered_at' => now(),
            ]);
            DB::afterCommit(fn () => app(FulfillmentWorkflowAdapter::class)->sync($locked->id, $adminId, $note));

            $hasOutstandingFulfillment = VendorFulfillment::query()
                ->where('order_id', $order->id)
                ->where('status', '<>', 'delivered')
                ->exists();
            if (! $hasOutstandingFulfillment && $order->status !== 'delivered') {
                $order->update(['status' => 'delivered']);
                OrderStatusHistory::query()->create([
                    'order_id' => $order->id,
                    'from_status' => 'paid',
                    'to_status' => 'delivered',
                    'actor_user_id' => $adminId,
                    'note' => 'All seller fulfillments have confirmed delivery.',
                ]);
                DB::afterCommit(fn () => app(OrderWorkflowAdapter::class)->sync($order->id, $adminId, 'All seller fulfillments have confirmed delivery.'));
            }
        }, 3);
    }

    private function toMinor(string $value): int
    {
        if (! preg_match('/^\d{1,9}(?:\.\d{1,9})?$/', $value)) {
            throw new RuntimeException('Settlement supports amounts with up to 9 whole and 9 fractional digits.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return ((int) $whole * 1000000000) + (int) str_pad($fraction, 9, '0');
    }

    private function fromMinor(int $value): string
    {
        return intdiv($value, 1000000000).'.'.str_pad((string) ($value % 1000000000), 9, '0', STR_PAD_LEFT);
    }

    private function commissionMinor(int $grossMinor, int $basisPoints): int
    {
        if ($basisPoints < 0 || $basisPoints > 10000) {
            throw new RuntimeException('Commission basis points are outside the allowed range.');
        }
        $whole = intdiv($grossMinor, 10000) * $basisPoints;
        $remainder = intdiv((($grossMinor % 10000) * $basisPoints) + 5000, 10000);
        return min($grossMinor, $whole + $remainder);
    }
}
