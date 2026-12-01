<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturnRequest;
use App\Models\PlatformSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderReturnService
{
    private const ACTIVE_STATUSES = ['requested', 'under_review', 'approved', 'item_received', 'refund_pending'];

    public function create(Order $order, OrderItem $item, User $buyer, string $quantity, string $reason, ?string $note): OrderReturnRequest
    {
        return DB::transaction(function () use ($order, $item, $buyer, $quantity, $reason, $note): OrderReturnRequest {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedItem = OrderItem::query()->whereKey($item->id)->where('order_id', $lockedOrder->id)->lockForUpdate()->firstOrFail();

            if ((int) $lockedOrder->user_id !== (int) $buyer->id) {
                abort(404);
            }
            if ($lockedOrder->status === 'cancelled' || ! $lockedOrder->paymentAttempts()
                ->where('status', 'succeeded')
                ->where('amount', $lockedOrder->grand_total)
                ->where('currency_code', $lockedOrder->currency_code)
                ->exists()) {
                throw ValidationException::withMessages(['order' => 'Returns require a paid order with a verified successful payment.']);
            }
            if (! $lockedItem->store_id || ! $lockedOrder->fulfillments()
                ->where('store_id', $lockedItem->store_id)
                ->where('status', 'delivered')->exists()) {
                throw ValidationException::withMessages(['order_item_id' => 'This item must be confirmed delivered before a return can be requested.']);
            }

            $windowDays = max(0, min(365, (int) PlatformSetting::read('returns.window_days', 30)));
            if (! $lockedOrder->placed_at || $lockedOrder->placed_at->lt(now()->subDays($windowDays))) {
                throw ValidationException::withMessages(['order' => 'The return window for this order has expired.']);
            }

            $requestedMilli = $this->quantityToMilli($quantity);
            $purchasedMilli = $this->quantityToMilli((string) $lockedItem->quantity);
            $alreadyRequestedMilli = 0;
            $prior = OrderReturnRequest::query()->where('order_item_id', $lockedItem->id)
                ->whereIn('status', self::ACTIVE_STATUSES)->lockForUpdate()->pluck('quantity');
            foreach ($prior as $priorQuantity) {
                $alreadyRequestedMilli += $this->quantityToMilli((string) $priorQuantity);
            }
            if ($requestedMilli <= 0 || $requestedMilli + $alreadyRequestedMilli > $purchasedMilli) {
                throw ValidationException::withMessages(['quantity' => 'Requested return quantity exceeds the remaining eligible quantity.']);
            }

            $returnRequest = OrderReturnRequest::query()->create([
                'request_number' => 'RET-'.strtoupper(Str::random(14)),
                'order_id' => $lockedOrder->id,
                'order_item_id' => $lockedItem->id,
                'user_id' => $buyer->id,
                'quantity' => intdiv($requestedMilli, 1000).'.'.str_pad((string) ($requestedMilli % 1000), 3, '0', STR_PAD_LEFT),
                'reason_code' => $reason,
                'buyer_note' => $note,
                'status' => 'requested',
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($returnRequest->id, $buyer->id, 'Buyer submitted a return request.'));
            return $returnRequest;
        }, 3);
    }

    public function review(OrderReturnRequest $request, int $adminId, string $decision, ?string $note): void
    {
        DB::transaction(function () use ($request, $adminId, $decision, $note): void {
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['requested', 'under_review'], true) || ! in_array($decision, ['approve', 'reject'], true)) {
                throw ValidationException::withMessages(['request' => 'This return request is no longer awaiting review.']);
            }
            $locked->update([
                'status' => $decision === 'approve' ? 'approved' : 'rejected',
                'admin_note' => $note,
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($locked->id, $adminId, $note ?? 'Administrator reviewed the return request.'));
        }, 3);
    }

    public function confirmItemReceived(OrderReturnRequest $request, int $adminId, string $note): void
    {
        DB::transaction(function () use ($request, $adminId, $note): void {
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['request' => 'Only approved returns can be marked as received.']);
            }
            $locked->update([
                'status' => 'item_received',
                'admin_note' => $note,
                'reviewed_by' => $adminId,
                'received_at' => now(),
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($locked->id, $adminId, $note));
        }, 3);
    }

    public function queueRefund(OrderReturnRequest $request, int $adminId, string $note): void
    {
        DB::transaction(function () use ($request, $adminId, $note): void {
            $locked = OrderReturnRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'item_received') {
                throw ValidationException::withMessages(['request' => 'The returned item must be received before refund review.']);
            }
            $locked->update([
                'status' => 'refund_pending',
                'admin_note' => $note,
                'reviewed_by' => $adminId,
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($locked->id, $adminId, $note));
        }, 3);
    }

    private function quantityToMilli(string $value): int
    {
        if (! preg_match('/^\d+(?:\.\d{1,3})?$/', $value)) {
            throw ValidationException::withMessages(['quantity' => 'Enter a valid quantity with up to three decimal places.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = ltrim($whole, '0') ?: '0';
        if (strlen($whole) > 10) {
            throw ValidationException::withMessages(['quantity' => 'Quantity is outside the supported range.']);
        }
        return ((int) $whole * 1000) + (int) str_pad($fraction, 3, '0');
    }
}
