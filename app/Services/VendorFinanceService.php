<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\VendorCommissionRule;
use App\Models\VendorProfile;
use App\Models\VendorWithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class VendorFinanceService
{
    public function balance(VendorProfile $vendor, string $currency): string
    {
        $entries = LedgerEntry::query()
            ->join('ledger_accounts', 'ledger_accounts.id', '=', 'ledger_entries.ledger_account_id')
            ->where('ledger_entries.vendor_profile_id', $vendor->id)
            ->where('ledger_entries.currency_code', strtoupper($currency))
            ->where('ledger_accounts.code', 'VENDOR_PAYABLE')
            ->get(['ledger_entries.debit', 'ledger_entries.credit']);

        $credits = 0;
        $debits = 0;
        foreach ($entries as $entry) {
            $credits += $this->toMinor((string) $entry->credit);
            $debits += $this->toMinor((string) $entry->debit);
        }

        return $this->fromMinor(max(0, $credits - $debits));
    }

    public function availableBalance(VendorProfile $vendor, string $currency, ?int $ignoreRequestId = null): string
    {
        $balance = $this->balance($vendor, $currency);
        $reservedAmounts = VendorWithdrawalRequest::query()
            ->where('vendor_profile_id', $vendor->id)
            ->where('currency_code', strtoupper($currency))
            ->whereIn('status', ['requested', 'approved'])
            ->when($ignoreRequestId !== null, fn ($query) => $query->where('id', '<>', $ignoreRequestId))
            ->pluck('amount');

        $reserved = 0;
        foreach ($reservedAmounts as $reservedAmount) {
            $reserved += $this->toMinor((string) $reservedAmount);
        }

        return $this->fromMinor(max(0, $this->toMinor($balance) - $reserved));
    }

    public function requestWithdrawal(VendorProfile $vendor, string $amount, string $currency, ?string $note): VendorWithdrawalRequest
    {
        return DB::transaction(function () use ($vendor, $amount, $currency, $note): VendorWithdrawalRequest {
            $lockedVendor = VendorProfile::query()->whereKey($vendor->id)->lockForUpdate()->firstOrFail();
            $currency = strtoupper($currency);
            $normalized = $this->normalize($amount);

            if ($normalized === '0.000000000' || ! preg_match('/^[A-Z]{3}$/', $currency)) {
                throw ValidationException::withMessages(['amount' => 'Enter a positive amount and a valid currency.']);
            }

            $available = $this->availableBalance($lockedVendor, $currency);
            if ($this->compare($normalized, $available) > 0) {
                throw ValidationException::withMessages(['amount' => 'The requested amount exceeds the available ledger balance.']);
            }

            return VendorWithdrawalRequest::query()->create([
                'request_number' => 'WDR-'.strtoupper(Str::random(14)),
                'vendor_profile_id' => $lockedVendor->id,
                'amount' => $normalized,
                'currency_code' => $currency,
                'status' => 'requested',
                'vendor_note' => $note,
            ]);
        }, 3);
    }

    public function review(VendorWithdrawalRequest $request, int $adminId, string $decision, ?string $note): void
    {
        DB::transaction(function () use ($request, $adminId, $decision, $note): void {
            $locked = VendorWithdrawalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'requested' || ! in_array($decision, ['approve', 'reject'], true)) {
                throw ValidationException::withMessages(['request' => 'This withdrawal request is no longer awaiting review.']);
            }

            if ($decision === 'approve') {
                $vendor = VendorProfile::query()->whereKey($locked->vendor_profile_id)->lockForUpdate()->firstOrFail();
                $available = $this->availableBalance($vendor, $locked->currency_code, $locked->id);
                if ($this->compare((string) $locked->amount, $available) > 0) {
                    throw ValidationException::withMessages(['request' => 'Available balance changed; this request cannot be approved.']);
                }
                $this->postTransfer($locked, 'VENDOR_PAYABLE', 'VENDOR_WITHDRAWAL_PAYABLE', 'Approved withdrawal '.$locked->request_number);
                $locked->update(['status' => 'approved', 'admin_note' => $note, 'reviewed_by' => $adminId, 'reviewed_at' => now()]);
                return;
            }

            $locked->update(['status' => 'rejected', 'admin_note' => $note, 'reviewed_by' => $adminId, 'reviewed_at' => now()]);
        }, 3);
    }

    public function markPaid(VendorWithdrawalRequest $request, int $adminId, string $reference): void
    {
        DB::transaction(function () use ($request, $adminId, $reference): void {
            $locked = VendorWithdrawalRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'approved') {
                throw ValidationException::withMessages(['request' => 'Only approved withdrawals can be marked paid.']);
            }

            $this->postTransfer($locked, 'VENDOR_WITHDRAWAL_PAYABLE', 'PAYMENT_CLEARING', 'Externally evidenced payout '.$locked->request_number.' / '.$reference);
            $locked->update(['status' => 'paid', 'payout_reference' => $reference, 'reviewed_by' => $adminId, 'paid_at' => now()]);
        }, 3);
    }

    public function commissionBasisPoints(?VendorProfile $vendor): int
    {
        if ($vendor) {
            $override = VendorCommissionRule::query()->where('scope_key', 'vendor:'.$vendor->id)
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', now()))
                ->first();
            if ($override) {
                return (int) $override->commission_bps;
            }
        }

        return (int) (VendorCommissionRule::query()->where('scope_key', 'platform')
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhere('effective_from', '<=', now()))
            ->value('commission_bps') ?? 1000);
    }

    private function postTransfer(VendorWithdrawalRequest $request, string $debitCode, string $creditCode, string $description): void
    {
        $debit = LedgerAccount::query()->where('code', $debitCode)->where('is_active', true)->firstOrFail();
        $credit = LedgerAccount::query()->where('code', $creditCode)->where('is_active', true)->firstOrFail();
        $sourceType = VendorWithdrawalRequest::class.':'.$debitCode;
        if (LedgerTransaction::query()->where('source_type', $sourceType)->where('source_id', $request->id)->exists()) {
            throw new RuntimeException('This withdrawal ledger transfer has already been posted.');
        }

        $ledger = LedgerTransaction::query()->create([
            'transaction_number' => 'LGR-'.strtoupper(Str::random(14)),
            'source_type' => $sourceType,
            'source_id' => $request->id,
            'description' => $description,
            'posted_at' => now(),
        ]);
        $amount = $this->normalize((string) $request->amount);
        $ledger->entries()->createMany([
            ['ledger_account_id' => $debit->id, 'vendor_profile_id' => $request->vendor_profile_id, 'currency_code' => $request->currency_code, 'debit' => $amount, 'credit' => '0.000000000', 'memo' => $description],
            ['ledger_account_id' => $credit->id, 'vendor_profile_id' => $request->vendor_profile_id, 'currency_code' => $request->currency_code, 'debit' => '0.000000000', 'credit' => $amount, 'memo' => $description],
        ]);
    }

    private function normalize(string $value): string
    {
        if (! preg_match('/^\d+(?:\.\d{1,9})?$/', $value)) {
            throw ValidationException::withMessages(['amount' => 'Enter a valid decimal amount.']);
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (ltrim($whole, '0') ?: '0').'.'.str_pad($fraction, 9, '0');
    }

    private function subtract(string $left, string $right): string
    {
        $a = $this->toMinor($left);
        $b = $this->toMinor($right);
        return $this->fromMinor(max(0, $a - $b));
    }

    private function compare(string $left, string $right): int
    {
        return $this->toMinor($left) <=> $this->toMinor($right);
    }

    private function toMinor(string $value): int
    {
        $normalized = $this->normalize($value);
        [$whole, $fraction] = explode('.', $normalized);
        if (strlen($whole) > 9) {
            throw new RuntimeException('Amount exceeds supported arithmetic range.');
        }
        return ((int) $whole * 1000000000) + (int) $fraction;
    }

    private function fromMinor(int $value): string
    {
        return intdiv($value, 1000000000).'.'.str_pad((string) ($value % 1000000000), 9, '0', STR_PAD_LEFT);
    }
}
