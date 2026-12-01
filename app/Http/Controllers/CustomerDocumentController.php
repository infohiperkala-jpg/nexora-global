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
        $ticketIds = $user->tickets()->pluck('id');
        $creditApplicationIds = $user->creditApplications()->pluck('id');
        $creditContractIds = $user->creditContracts()->pluck('id');
        $creditTransactionIds = DB::table('credit_transactions')->join('credit_contracts', 'credit_contracts.id', '=', 'credit_transactions.credit_contract_id')->where('credit_contracts.user_id', $user->id)->pluck('credit_transactions.id');
        $vendorProfile = $user->vendorProfile;
        $withdrawalIds = $vendorProfile ? DB::table('vendor_withdrawal_requests')->where('vendor_profile_id', $vendorProfile->id)->pluck('id') : collect();
        $ids = Document::query()->where('visibility', 'customer_shared')->where(function ($query) use ($user, $orderIds, $paymentIds, $returnIds, $ticketIds, $creditApplicationIds, $creditContractIds, $creditTransactionIds, $vendorProfile, $withdrawalIds): void {
            $query->where(fn ($q) => $q->where('documentable_type', 'customer')->where('documentable_id', $user->id));
            if ($orderIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'order')->whereIn('documentable_id', $orderIds));
            if ($paymentIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'payment_attempt')->whereIn('documentable_id', $paymentIds));
            if ($returnIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'return_request')->whereIn('documentable_id', $returnIds));
            if ($ticketIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'support_ticket')->whereIn('documentable_id', $ticketIds));
            if ($creditApplicationIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'credit_application')->whereIn('documentable_id', $creditApplicationIds));
            if ($creditContractIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'credit_contract')->whereIn('documentable_id', $creditContractIds));
            if ($creditTransactionIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'credit_transaction')->whereIn('documentable_id', $creditTransactionIds));
            if ($vendorProfile) $query->orWhere(fn ($q) => $q->where('documentable_type', 'vendor_profile')->where('documentable_id', $vendorProfile->id));
            if ($withdrawalIds->isNotEmpty()) $query->orWhere(fn ($q) => $q->where('documentable_type', 'vendor_withdrawal')->whereIn('documentable_id', $withdrawalIds));
        })->latest()->paginate(30);

        return view('account.documents.index', ['documents' => $ids]);
    }
}
