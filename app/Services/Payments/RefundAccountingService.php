<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\OrderItem;
use App\Models\OrderReturnRequest;
use App\Models\PaymentAttempt;
use App\Models\RefundAttempt;
use App\Models\VendorFulfillment;
use App\Models\VendorProfile;
use App\Services\OrderReturnWorkflowAdapter;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class RefundAccountingService
{
    public function account(RefundAttempt $attempt): LedgerTransaction
    {
        return DB::transaction(function () use ($attempt): LedgerTransaction {
            $snapshot = RefundAttempt::query()->findOrFail($attempt->id);
            $returnSnapshot = OrderReturnRequest::query()->findOrFail($snapshot->order_return_request_id);
            $item = OrderItem::query()->whereKey($returnSnapshot->order_item_id)->lockForUpdate()->firstOrFail();
            $locked = RefundAttempt::query()->whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'accounted' && $locked->ledger_transaction_id) {
                return LedgerTransaction::query()->findOrFail($locked->ledger_transaction_id);
            }
            if ($locked->status !== 'verified_pending_accounting' || ! $locked->verified_at) {
                throw new RuntimeException('Only a provider-verified refund can be accounted.');
            }

            $return = OrderReturnRequest::query()->whereKey($locked->order_return_request_id)->lockForUpdate()->firstOrFail();
            if (! in_array($return->status, ['refund_pending', 'partially_refunded'], true)) {
                throw new RuntimeException('Return request is not awaiting refund accounting.');
            }
            if ((int) $return->order_item_id !== (int) $item->id) {
                throw new RuntimeException('Return item changed while refund accounting was starting.');
            }
            $payment = PaymentAttempt::query()->whereKey($locked->payment_attempt_id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== 'succeeded' || (int) $payment->order_id !== (int) $return->order_id ||
                $payment->currency_code !== $locked->currency_code) {
                throw new RuntimeException('Refund is not linked to the original verified payment.');
            }
            $storeId = $item->store_id;
            if (! $storeId) {
                throw new RuntimeException('Returned item has no seller store.');
            }
            $fulfillment = VendorFulfillment::query()->where('order_id', $return->order_id)
                ->where('store_id', $storeId)->where('status', 'delivered')->firstOrFail();
            $vendor = VendorProfile::query()->whereKey($fulfillment->store()->value('vendor_profile_id'))->lockForUpdate()->firstOrFail();

            $original = LedgerTransaction::query()->where('source_type', VendorFulfillment::class)
                ->where('source_id', $fulfillment->id)->with('entries.account')->firstOrFail();
            $currency = strtoupper($locked->currency_code);
            $gross = '0.000000000';
            $commission = '0.000000000';
            $vendorNet = '0.000000000';
            foreach ($original->entries as $entry) {
                if ($entry->currency_code !== $currency) {
                    throw new RuntimeException('Original settlement currency does not match the refund.');
                }
                if ($entry->account->code === 'CUSTOMER_ORDER_LIABILITY') {
                    $gross = DecimalAmount::add($gross, (string) $entry->debit);
                } elseif ($entry->account->code === 'PLATFORM_COMMISSION_REVENUE') {
                    $commission = DecimalAmount::add($commission, (string) $entry->credit);
                } elseif ($entry->account->code === 'VENDOR_PAYABLE') {
                    $vendorNet = DecimalAmount::add($vendorNet, (string) $entry->credit);
                }
            }
            if (DecimalAmount::compare($gross, '0') <= 0 ||
                DecimalAmount::compare(DecimalAmount::add($commission, $vendorNet), $gross) !== 0 ||
                DecimalAmount::compare($locked->amount, $gross) > 0) {
                throw new RuntimeException('Original fulfillment settlement is incomplete or inconsistent.');
            }

            $commissionEntry = $original->entries->first(fn ($entry) => $entry->account->code === 'PLATFORM_COMMISSION_REVENUE');
            if (! $commissionEntry || ! preg_match('/at ([0-9]{1,5}) basis points/', (string) $commissionEntry->memo, $matches)) {
                throw new RuntimeException('Original commission rate cannot be reconstructed safely.');
            }
            $bps = (int) $matches[1];
            if ($bps < 0 || $bps > 10000) {
                throw new RuntimeException('Original commission rate is outside supported bounds.');
            }

            $itemLine = DecimalAmount::normalize((string) $item->line_total);
            $returnCap = DecimalAmount::multiply((string) $item->unit_price, (string) $return->quantity);
            if (DecimalAmount::compare($returnCap, $itemLine) > 0) {
                $returnCap = $itemLine;
            }
            $storeLineTotal = '0.000000000';
            foreach (OrderItem::query()->where('order_id', $return->order_id)->where('store_id', $storeId)->get() as $storeItem) {
                $storeLineTotal = DecimalAmount::add($storeLineTotal, (string) $storeItem->line_total);
            }
            if (DecimalAmount::compare($storeLineTotal, $gross) !== 0) {
                throw new RuntimeException('Original fulfillment settlement does not match the store order lines.');
            }
            $priorRefunds = RefundAttempt::query()->whereHas('returnRequest', fn ($query) => $query->where('order_item_id', $item->id))
                ->whereIn('status', ['verified_pending_accounting', 'accounted'])
                ->where('id', '<>', $locked->id)->lockForUpdate()->get();
            $priorItemRefund = '0.000000000';
            $priorCommission = '0.000000000';
            foreach ($priorRefunds as $prior) {
                $priorItemRefund = DecimalAmount::add($priorItemRefund, (string) $prior->amount);
                $priorCommission = DecimalAmount::add($priorCommission, (string) ($prior->commission_component ?? '0'));
            }
            if (DecimalAmount::compare(DecimalAmount::add($priorItemRefund, (string) $locked->amount), $itemLine) > 0) {
                throw new RuntimeException('Cumulative refunds exceed the original order line value.');
            }

            $lineCommissionCap = $this->commissionMinor($this->toMinor($itemLine), $bps);
            $calculatedCommission = $this->commissionMinor($this->toMinor((string) $locked->amount), $bps);
            $remainingCommission = max(0, $lineCommissionCap - $this->toMinor($priorCommission));
            $commissionMinor = min($calculatedCommission, $remainingCommission);
            $refundMinor = $this->toMinor((string) $locked->amount);
            $vendorMinor = $refundMinor - $commissionMinor;
            if ($refundMinor <= 0 || $vendorMinor < 0) {
                throw new RuntimeException('Refund allocation is invalid.');
            }

            $accounts = LedgerAccount::query()->whereIn('code', [
                'PAYMENT_CLEARING', 'VENDOR_PAYABLE', 'VENDOR_RECOVERY_RECEIVABLE', 'PLATFORM_COMMISSION_REVENUE',
            ])->where('is_active', true)->get()->keyBy('code');
            foreach (['PAYMENT_CLEARING', 'VENDOR_PAYABLE', 'VENDOR_RECOVERY_RECEIVABLE', 'PLATFORM_COMMISSION_REVENUE'] as $code) {
                if (! $accounts->has($code)) {
                    throw new RuntimeException('Required refund ledger account is not configured: '.$code);
                }
            }

            $payableCredits = '0.000000000';
            $payableDebits = '0.000000000';
            $payableEntries = LedgerEntry::query()->where('vendor_profile_id', $vendor->id)
                ->where('currency_code', $currency)
                ->where('ledger_account_id', $accounts['VENDOR_PAYABLE']->id)->get();
            foreach ($payableEntries as $entry) {
                $payableCredits = DecimalAmount::add($payableCredits, (string) $entry->credit);
                $payableDebits = DecimalAmount::add($payableDebits, (string) $entry->debit);
            }
            $payableBalance = DecimalAmount::compare($payableCredits, $payableDebits) > 0
                ? $this->subtract($payableCredits, $payableDebits)
                : '0.000000000';

            $payableAvailableMinor = $this->toMinor($payableBalance);
            $payableRecoveryMinor = min($vendorMinor, $payableAvailableMinor);
            $receivableMinor = $vendorMinor - $payableRecoveryMinor;
            if ($payableRecoveryMinor + $receivableMinor + $commissionMinor !== $refundMinor) {
                throw new RuntimeException('Refund reversal journal does not balance.');
            }

            $sourceType = RefundAttempt::class;
            if (LedgerTransaction::query()->where('source_type', $sourceType)->where('source_id', $locked->id)->exists()) {
                throw new RuntimeException('A refund journal already exists but the attempt is not marked accounted.');
            }

            $ledger = LedgerTransaction::query()->create([
                'transaction_number' => 'LGR-'.strtoupper(Str::random(14)),
                'source_type' => $sourceType,
                'source_id' => $locked->id,
                'description' => 'Settlement-aware refund '.$locked->attempt_number,
                'posted_at' => now(),
            ]);
            $entries = [];
            if ($payableRecoveryMinor > 0) {
                $entries[] = ['ledger_account_id' => $accounts['VENDOR_PAYABLE']->id, 'vendor_profile_id' => $vendor->id, 'debit' => $this->fromMinor($payableRecoveryMinor), 'credit' => '0.000000000', 'memo' => 'Recover unpaid vendor payable for verified refund'];
            }
            if ($receivableMinor > 0) {
                $entries[] = ['ledger_account_id' => $accounts['VENDOR_RECOVERY_RECEIVABLE']->id, 'vendor_profile_id' => $vendor->id, 'debit' => $this->fromMinor($receivableMinor), 'credit' => '0.000000000', 'memo' => 'Vendor recovery receivable for previously paid proceeds'];
            }
            if ($commissionMinor > 0) {
                $entries[] = ['ledger_account_id' => $accounts['PLATFORM_COMMISSION_REVENUE']->id, 'vendor_profile_id' => $vendor->id, 'debit' => $this->fromMinor($commissionMinor), 'credit' => '0.000000000', 'memo' => 'Reverse original platform commission on refunded goods'];
            }
            $entries[] = ['ledger_account_id' => $accounts['PAYMENT_CLEARING']->id, 'vendor_profile_id' => null, 'debit' => '0.000000000', 'credit' => $this->fromMinor($refundMinor), 'memo' => 'Verified provider refund paid to customer'];
            foreach ($entries as &$entry) {
                $entry['currency_code'] = $currency;
            }
            unset($entry);
            $ledger->entries()->createMany($entries);

            $locked->update([
                'status' => 'accounted',
                'vendor_component' => $this->fromMinor($vendorMinor),
                'commission_component' => $this->fromMinor($commissionMinor),
                'ledger_transaction_id' => $ledger->id,
                'accounted_at' => now(),
            ]);

            $accountedForRequest = '0.000000000';
            $allAttempts = RefundAttempt::query()->where('order_return_request_id', $return->id)
                ->whereIn('status', ['accounted'])->get();
            foreach ($allAttempts as $accounted) {
                $accountedForRequest = DecimalAmount::add($accountedForRequest, (string) $accounted->amount);
            }
            $return->update([
                'status' => DecimalAmount::compare($accountedForRequest, $returnCap) >= 0 ? 'refunded' : 'partially_refunded',
            ]);
            DB::afterCommit(fn () => app(OrderReturnWorkflowAdapter::class)->sync($return->id, null, 'Verified refund has been posted to the ledger.'));

            return $ledger;
        }, 3);
    }

    private function commissionMinor(int $gross, int $bps): int
    {
        $whole = intdiv($gross, 10000) * $bps;
        $remainder = intdiv((($gross % 10000) * $bps) + 5000, 10000);
        return min($gross, $whole + $remainder);
    }

    private function toMinor(string $value): int
    {
        $value = DecimalAmount::normalize($value);
        [$whole, $fraction] = explode('.', $value);
        if (strlen($whole) > 9) {
            throw new RuntimeException('Refund accounting supports up to nine whole digits.');
        }
        return ((int) $whole * 1000000000) + (int) $fraction;
    }

    private function fromMinor(int $value): string
    {
        return intdiv($value, 1000000000).'.'.str_pad((string) ($value % 1000000000), 9, '0', STR_PAD_LEFT);
    }

    private function subtract(string $left, string $right): string
    {
        $a = $this->toMinor($left);
        $b = $this->toMinor($right);
        if ($b > $a) {
            throw new RuntimeException('Ledger balance calculation would become negative.');
        }
        return $this->fromMinor($a - $b);
    }
}
