<?php

declare(strict_types=1);

namespace App\\Http\\Controllers;

use App\\Models\\Order;
use App\\Models\\OrderItem;
use App\\Services\\OrderReturnService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;

class OrderReturnController extends Controller
{
    public function store(Request $request, Order $order, OrderReturnService $service): RedirectResponse
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 404);
        $data = $request->validate([
            'order_item_id' => ['required', 'integer', 'exists:order_items,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:10000000000', 'regex:/^\\d+(?:\\.\\d{1,3})?$/'],
            'reason_code' => ['required', 'in:damaged,not_as_described,wrong_item,missing_parts,other'],
            'buyer_note' => ['nullable', 'string', 'max:500'],
        ]);
        $item = OrderItem::query()->whereKey($data['order_item_id'])->where('order_id', $order->id)->firstOrFail();
        $return = $service->create($order, $item, $request->user(), (string) $data['quantity'], $data['reason_code'], $data['buyer_note'] ?? null);

        return back()->with('status', 'Return request '.$return->request_number.' has been submitted for review.');
    }
}
