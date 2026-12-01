<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\AccountingFiscalYear;
use App\Models\AccountingPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class FiscalPeriodClosingService
{
    public function closePeriod(AccountingPeriod $period, int $actorId): AccountingPeriod
    {
        return DB::transaction(function () use ($period, $actorId): AccountingPeriod {
            $locked = AccountingPeriod::query()->lockForUpdate()->findOrFail($period->id);
            if ($locked->status !== 'open') {
                throw new RuntimeException('Only an open accounting period can be closed.');
            }
            $year = AccountingFiscalYear::query()->lockForUpdate()->findOrFail($locked->fiscal_year_id);
            if ($year->status !== 'open') {
                throw new RuntimeException('The fiscal year is closed.');
            }
            if ($locked->journals()->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages([
                    'period' => 'This period contains draft journals. Post or remove every draft before closing it.',
                ]);
            }
            $locked->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => $actorId,
            ])->save();

            return $locked->fresh(['fiscalYear']);
        }, 3);
    }

    public function closeFiscalYear(AccountingFiscalYear $year, int $actorId): AccountingFiscalYear
    {
        return DB::transaction(function () use ($year, $actorId): AccountingFiscalYear {
            $locked = AccountingFiscalYear::query()->lockForUpdate()->findOrFail($year->id);
            if ($locked->status !== 'open') {
                throw new RuntimeException('Only an open fiscal year can be closed.');
            }
            $periods = $locked->periods()->lockForUpdate()->get();
            if ($periods->isEmpty() || $periods->contains(fn (AccountingPeriod $period): bool => $period->status !== 'closed')) {
                throw ValidationException::withMessages([
                    'fiscal_year' => 'Close every accounting period before closing the fiscal year.',
                ]);
            }
            if ($locked->journals()->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages([
                    'fiscal_year' => 'The fiscal year contains draft journals and cannot be closed.',
                ]);
            }
            $locked->forceFill([
                'status' => 'closed',
                'closed_at' => now(),
                'closed_by' => $actorId,
            ])->save();

            return $locked->fresh();
        }, 3);
    }
}
