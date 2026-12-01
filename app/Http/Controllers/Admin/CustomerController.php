<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AccountingAccount;
use App\Models\PaymentAttempt;
use App\Models\CreditApplication;
use App\Models\DocumentFolder;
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
        $paymentAttempts = PaymentAttempt::query()->with(['order', 'paymentMethod'])->whereHas('order', fn ($query) => $query->where('user_id', $customer->id))->latest()->limit(50)->get();
        $orderIds = $customer->orders()->pluck('id');
        $paymentIds = DB::table('payment_attempts')->join('orders', 'orders.id', '=', 'payment_attempts.order_id')->where('orders.user_id', $customer->id)->pluck('payment_attempts.id');
        $returnIds = $customer->returnRequests()->pluck('id');
        $tickets = $customer->tickets()->latest()->limit(30)->get();
        $ticketDocuments = DB::table('documents')->where('documentable_type', 'support_ticket')->whereIn('documentable_id', $tickets->pluck('id'))->latest()->get()->groupBy('documentable_id');
        $ticketCount = $customer->tickets()->count();
        $creditApplications = $customer->creditApplications()->with('product','contract')->latest()->limit(30)->get();
        $creditContracts = $customer->creditContracts()->with('product','installments','transactions')->latest()->limit(30)->get();
        $creditTransactionIds = DB::table('credit_transactions')->join('credit_contracts','credit_contracts.id','=','credit_transactions.credit_contract_id')->where('credit_contracts.user_id',$customer->id)->pluck('credit_transactions.id');
        $creditDocuments = DB::table('documents')->where(function ($query) use ($creditApplications, $creditContracts, $creditTransactionIds): void {
            $query->where(fn ($q) => $q->where('documentable_type','credit_application')->whereIn('documentable_id',$creditApplications->pluck('id')))
                ->orWhere(fn ($q) => $q->where('documentable_type','credit_contract')->whereIn('documentable_id',$creditContracts->pluck('id')))
                ->orWhere(fn ($q) => $q->where('documentable_type','credit_transaction')->whereIn('documentable_id',$creditTransactionIds));
        })->latest()->get()->groupBy(fn ($doc) => $doc->documentable_type.':'.$doc->documentable_id);
        $folders = DocumentFolder::query()->with('parent')->withCount('documents')->where('owner_user_id', $customer->id)->orderBy('name')->get();
        $documents = DB::table('documents')->where('documentable_type', 'customer')
            ->where('documentable_id', $customer->id)->latest()->get();
        $orderDocuments = DB::table('documents')->where('documentable_type', 'order')->whereIn('documentable_id', $orderIds)->latest()->get()->groupBy('documentable_id');
        $paymentDocuments = DB::table('documents')->where('documentable_type', 'payment_attempt')->whereIn('documentable_id', $paymentIds)->latest()->get()->groupBy('documentable_id');
        $returnDocuments = DB::table('documents')->where('documentable_type', 'return_request')->whereIn('documentable_id', $returnIds)->latest()->get()->groupBy('documentable_id');
        $withdrawals = $customer->vendorProfile
            ? DB::table('vendor_withdrawal_requests')->where('vendor_profile_id', $customer->vendorProfile->id)->latest()->get()
            : collect();
        $withdrawalDocuments = $customer->vendorProfile ? DB::table('documents')->where('documentable_type', 'vendor_withdrawal')->whereIn('documentable_id', $withdrawals->pluck('id'))->latest()->get()->groupBy('documentable_id') : collect();
        $vendorDocuments = $customer->vendorProfile ? DB::table('documents')->where('documentable_type', 'vendor_profile')->where('documentable_id', $customer->vendorProfile->id)->latest()->get() : collect();
        $returns = $customer->returnRequests()->with('order')->latest()->limit(30)->get();
        $returnCount = $customer->returnRequests()->count();
        $documentCount = $documents->count() + $orderDocuments->flatten(1)->count() + $paymentDocuments->flatten(1)->count() + $returnDocuments->flatten(1)->count() + $ticketDocuments->flatten(1)->count() + $creditDocuments->flatten(1)->count() + $withdrawalDocuments->flatten(1)->count() + $vendorDocuments->count();
        $archiveDocuments = collect()
            ->concat($documents)
            ->concat($orderDocuments->flatten(1))
            ->concat($paymentDocuments->flatten(1))
            ->concat($returnDocuments->flatten(1))
            ->concat($ticketDocuments->flatten(1))
            ->concat($creditDocuments->flatten(1))
            ->concat($withdrawalDocuments->flatten(1))
            ->concat($vendorDocuments)
            ->map(function ($document) {
                $document->record_label = str_replace('_', ' ', ucfirst($document->documentable_type)).' #'.$document->documentable_id;
                return $document;
            })->sortByDesc('created_at')->values();
        $accountingAccounts = AccountingAccount::query()->where('allows_posting', true)->where('is_active', true)->orderBy('code')->get();
        $vendorLedger = $customer->vendorProfile
            ? DB::table('ledger_entries')->where('vendor_profile_id', $customer->vendorProfile->id)->orderByDesc('id')->limit(30)->get()
            : collect();

        return view('admin.customers.show', compact(
            'customer', 'orders', 'documents', 'archiveDocuments', 'folders', 'withdrawals', 'returns', 'vendorLedger', 'paymentAttempts', 'returnCount', 'documentCount', 'tickets', 'ticketDocuments', 'ticketCount', 'creditApplications', 'creditContracts', 'creditDocuments', 'orderDocuments', 'paymentDocuments', 'returnDocuments', 'withdrawalDocuments', 'vendorDocuments', 'accountingAccounts'
        ));
    }
}
