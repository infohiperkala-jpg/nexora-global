<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingAccount;
use App\Models\AccountingJournal;
use App\Models\AccountingPeriod;
use App\Models\PlatformCurrency;
use App\Models\User;
use App\Models\VendorProfile;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

final class JournalPostingService
{
    /**
     * Create a draft from already-calculated, immutable amount/rate snapshots.
     * Each line requires account_id, currency_code, debit, credit,
     * base_debit, base_credit and exchange_rate.
     */
    public function createDraft(array $header, array $lines): AccountingJournal
    {
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['lines' => 'A journal requires at least two lines.']);
        }

        return DB::transaction(function () use ($header, $lines): AccountingJournal {
            $period = AccountingPeriod::query()->lockForUpdate()->findOrFail($header['period_id']);
            if ($period->status !== 'open'
                || $header['accounting_date'] < $period->starts_on->toDateString()
                || $header['accounting_date'] > $period->ends_on->toDateString()) {
                throw ValidationException::withMessages(['accounting_date' => 'The accounting date is outside an open period.']);
            }

            $year = $period->fiscalYear()->lockForUpdate()->firstOrFail();
            if ($year->status !== 'open'
                || $header['accounting_date'] < $year->starts_on->toDateString()
                || $header['accounting_date'] > $year->ends_on->toDateString()) {
                throw ValidationException::withMessages(['accounting_date' => 'The fiscal year is not open for this date.']);
            }

            if ($year->base_currency_code !== null) {
                $defaultCurrency = PlatformCurrency::query()->where('is_default', true)->first();
                if (! $defaultCurrency || $defaultCurrency->code !== $year->base_currency_code) {
                    throw ValidationException::withMessages(['accounting_date' => 'The platform base currency differs from this fiscal year snapshot. Restore the fiscal-year base currency before posting.']);
                }
            }

            $journal = AccountingJournal::query()->create([
                'fiscal_year_id' => $year->id,
                'period_id' => $period->id,
                'journal_number' => $header['journal_number'],
                'document_date' => $header['document_date'],
                'accounting_date' => $header['accounting_date'],
                'source_type' => $header['source_type'] ?? null,
                'source_id' => $header['source_id'] ?? null,
                'description' => $header['description'],
                'status' => 'draft',
                'created_by' => $header['created_by'] ?? null,
            ]);

            foreach ($lines as $line) {
                $account = AccountingAccount::query()->lockForUpdate()->findOrFail($line['account_id']);
                if (! $account->is_active || ! $account->allows_posting) {
                    throw ValidationException::withMessages(['lines' => 'A journal line uses an inactive or non-posting account.']);
                }

                $debit = DecimalAmount::normalize((string) $line['debit']);
                $credit = DecimalAmount::normalize((string) $line['credit']);
                $baseDebit = DecimalAmount::normalize((string) $line['base_debit']);
                $baseCredit = DecimalAmount::normalize((string) $line['base_credit']);
                $rate = DecimalAmount::normalize((string) $line['exchange_rate'], 12);

                if (DecimalAmount::compare($rate, '0', 12) <= 0
                    || (DecimalAmount::compare($debit, '0') > 0) === (DecimalAmount::compare($credit, '0') > 0)
                    || (DecimalAmount::compare($baseDebit, '0') > 0) === (DecimalAmount::compare($baseCredit, '0') > 0)
                    || (DecimalAmount::compare($debit, '0') > 0) !== (DecimalAmount::compare($baseDebit, '0') > 0)) {
                    throw ValidationException::withMessages(['lines' => 'Each line must contain one positive debit or credit and a positive exchange rate.']);
                }

                $partyType = $line['party_type'] ?? null;
                $partyId = isset($line['party_id']) && $line['party_id'] !== '' ? (int) $line['party_id'] : null;
                if (($partyType === null) !== ($partyId === null)) {
                    throw ValidationException::withMessages(['lines' => 'Choose both a party type and party ID, or leave both empty.']);
                }
                if ($partyType !== null) {
                    $exists = match ($partyType) {
                        'customer' => User::query()->whereKey($partyId)->exists(),
                        'vendor' => VendorProfile::query()->whereKey($partyId)->exists(),
                        default => false,
                    };
                    if (! $exists) {
                        throw ValidationException::withMessages(['lines' => 'The selected accounting party does not exist.']);
                    }
                }

                $journal->lines()->create([
                    'account_id' => $account->id,
                    'currency_code' => strtoupper($line['currency_code']),
                    'debit' => $debit,
                    'credit' => $credit,
                    'base_debit' => $baseDebit,
                    'base_credit' => $baseCredit,
                    'exchange_rate' => $rate,
                    'description' => $line['description'] ?? null,
                    'party_type' => $partyType,
                    'party_id' => $partyId,
                ]);
            }

            return $journal->load('lines.account');
        }, 3);
    }

    public function post(AccountingJournal $journal, int $actorId): AccountingJournal
    {
        return DB::transaction(function () use ($journal, $actorId): AccountingJournal {
            $locked = AccountingJournal::query()->lockForUpdate()->findOrFail($journal->id);
            if ($locked->status !== 'draft') {
                throw new RuntimeException('Only draft journals can be posted.');
            }

            $period = AccountingPeriod::query()->lockForUpdate()->findOrFail($locked->period_id);
            $year = $period->fiscalYear()->lockForUpdate()->firstOrFail();
            if ($period->status !== 'open' || $year->status !== 'open') {
                throw new RuntimeException('The fiscal period or fiscal year is closed.');
            }

            $lines = $locked->lines()->with('account')->get();
            if ($lines->count() < 2) {
                throw new RuntimeException('A journal requires at least two lines.');
            }

            $debits = '0.000000000';
            $credits = '0.000000000';
            foreach ($lines as $line) {
                if (! $line->account || ! $line->account->is_active || ! $line->account->allows_posting) {
                    throw new RuntimeException('A journal account is inactive or cannot receive postings.');
                }
                $debits = DecimalAmount::add($debits, (string) $line->base_debit);
                $credits = DecimalAmount::add($credits, (string) $line->base_credit);
            }

            if (DecimalAmount::compare($debits, '0') <= 0 || DecimalAmount::compare($debits, $credits) !== 0) {
                throw new RuntimeException('Journal base-currency debits and credits must be equal and greater than zero.');
            }

            $locked->forceFill([
                'status' => 'posted',
                'posted_by' => $actorId,
                'posted_at' => now(),
            ])->save();

            return $locked->fresh(['lines.account', 'period', 'fiscalYear']);
        }, 3);
    }
}
