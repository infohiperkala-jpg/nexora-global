<?php

declare(strict_types=1);

namespace App\Services\Documents;

use App\Models\Order;
use App\Models\OrderReturnRequest;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Models\SupportTicket;
use App\Models\CreditApplication;
use App\Models\CreditContract;
use App\Models\CreditTransaction;
use App\Models\VendorProfile;
use App\Models\SupplierInvoicePayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class DocumentEntityResolver
{
    /** @return array{model: Model, owner_user_id: ?int} */
    public function resolve(string $type, int $id): array
    {
        $resolved = match ($type) {
            'customer' => $this->customer($id),
            'order' => $this->owned(Order::query()->findOrFail($id), 'user_id'),
            'return_request' => $this->owned(OrderReturnRequest::query()->findOrFail($id), 'user_id'),
            'support_ticket' => $this->owned(SupportTicket::query()->findOrFail($id), 'user_id'),
            'credit_application' => $this->owned(CreditApplication::query()->findOrFail($id), 'user_id'),
            'credit_contract' => $this->owned(CreditContract::query()->findOrFail($id), 'user_id'),
            'credit_transaction' => $this->creditTransaction($id),
            'payment_attempt' => $this->payment($id),
            'vendor_profile' => $this->vendor($id),
            'vendor_withdrawal' => $this->withdrawal($id),
            'supplier_invoice_payment' => $this->supplierInvoicePayment($id),
            'accounting_journal' => ['model' => DB::table('accounting_journals')->where('id', $id)->first() ?? throw new InvalidArgumentException('Record not found.'), 'owner_user_id' => null],
            default => throw new InvalidArgumentException('Unsupported document record type.'),
        };

        return $resolved;
    }

    private function customer(int $id): array
    {
        $user = User::query()->findOrFail($id);
        return ['model' => $user, 'owner_user_id' => (int) $user->id];
    }

    private function owned(Model $model, string $key): array
    {
        return ['model' => $model, 'owner_user_id' => (int) $model->{$key}];
    }

    private function creditTransaction(int $id): array
    {
        $transaction = CreditTransaction::query()->with('contract')->findOrFail($id);
        return ['model' => $transaction, 'owner_user_id' => (int) $transaction->contract->user_id];
    }

    private function payment(int $id): array
    {
        $attempt = PaymentAttempt::query()->with('order')->findOrFail($id);
        return ['model' => $attempt, 'owner_user_id' => (int) $attempt->order->user_id];
    }

    private function vendor(int $id): array
    {
        $vendor = VendorProfile::query()->findOrFail($id);
        return ['model' => $vendor, 'owner_user_id' => (int) $vendor->user_id];
    }

    private function supplierInvoicePayment(int $id): array
    {
        $payment = SupplierInvoicePayment::query()->with('invoice.supplier')->findOrFail($id);
        return ['model' => $payment, 'owner_user_id' => null];
    }

    private function withdrawal(int $id): array
    {
        $row = DB::table('vendor_withdrawal_requests')->join('vendor_profiles', 'vendor_profiles.id', '=', 'vendor_withdrawal_requests.vendor_profile_id')->where('vendor_withdrawal_requests.id', $id)->select('vendor_withdrawal_requests.*', 'vendor_profiles.user_id')->first();
        abort_unless($row, 404);
        return ['model' => $row, 'owner_user_id' => (int) $row->user_id];
    }
}