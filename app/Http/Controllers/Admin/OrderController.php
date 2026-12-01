<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function show(Order $order): View
    {
        $order->load(['user', 'items.store', 'statusHistory.actor', 'fulfillments.store', 'paymentAttempts.paymentMethod', 'returnRequests.refundAttempts']);
        $orderDocuments = DB::table('documents')->where('documentable_type', 'order')->where('documentable_id', $order->id)->latest()->get();
        $paymentDocuments = DB::table('documents')->where('documentable_type', 'payment_attempt')->whereIn('documentable_id', $order->paymentAttempts->pluck('id'))->latest()->get()->groupBy('documentable_id');
        $returnDocuments = DB::table('documents')->where('documentable_type', 'return_request')->whereIn('documentable_id', $order->returnRequests->pluck('id'))->latest()->get()->groupBy('documentable_id');

        return view('admin.orders.show', compact('order', 'orderDocuments', 'paymentDocuments', 'returnDocuments'));
    }
}
