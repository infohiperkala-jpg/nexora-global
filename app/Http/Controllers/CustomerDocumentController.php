<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerDocumentController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $orderIds = $user->orders()->pluck('id');
        $paymentIds = DB::table('payment_attempts')->join('orders', 'orders.id', '=', 'payment_attempts.order_id')->where('orders.user_id', $user->id)->pluck('payment_attempts.id');
        $returnIds = $user->returnRequests()->pluck('id');
        $ids = Document::query()->where('visibility', 'customer_shared')->where(function ($query) use ($user, $orderIds, $paymentIds, $returnIds): void {
            $query->where(fn ($q) => $q->where('documentable_type', 'customer')->where('documentable_id', $user->id));
            if ($orderIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'order')->whereIn('documentable_id', $orderIds));
            if ($paymentIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'payment_attempt')->whereIn('documentable_id', $paymentIds));
            if ($returnIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'return_request')->whereIn('documentable_id', $returnIds));
        })->latest()->paginate(30);

        return view('account.documents.index', ['documents' => $ids]);
    }
}
