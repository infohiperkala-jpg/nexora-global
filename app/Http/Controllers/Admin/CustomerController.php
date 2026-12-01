<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $query = User::query()->with(['roles', 'vendorProfile']);
        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($builder) => $builder->where('name', 'like', $term)
                ->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term));
        }

        return view('admin.customers.index', [
            'customers' => $query->withCount('orders')->latest()->paginate(30)->withQueryString(),
        ]);
    }

    public function show(User $customer): View
    {
        $customer->load(['roles', 'vendorProfile.stores']);
        $orders = $customer->orders()->with(['items', 'paymentAttempts.paymentMethod', 'returnRequests.refundAttempts'])
            ->latest()->paginate(15, ['*'], 'orders_page');
        $documents = DB::table('documents')->where('documentable_type', 'customer')
            ->where('documentable_id', $customer->id)->latest()->get();
        $withdrawals = $customer->vendorProfile
            ? DB::table('vendor_withdrawal_requests')->where('vendor_profile_id', $customer->vendorProfile->id)->latest()->get()
            : collect();
        $returns = $customer->returnRequests()->with('order')->latest()->limit(30)->get();
        $vendorLedger = $customer->vendorProfile
            ? DB::table('ledger_entries')->where('vendor_profile_id', $customer->vendorProfile->id)->orderByDesc('id')->limit(30)->get()
            : collect();

        return view('admin.customers.show', compact(
            'customer', 'orders', 'documents', 'withdrawals', 'returns', 'vendorLedger'
        ));
    }
}
