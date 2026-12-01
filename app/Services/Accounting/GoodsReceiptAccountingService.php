<?php

declare(strict_types=1);

namespace App\\Services\\Accounting;

use App\\Models\\AccountingFiscalYear;
use App\\Models\\AccountingJournal;
use App\\Models\\AccountingPeriod;
use App\\Models\\InventoryAccountMapping;
use App\\Models\\PurchaseOrder;
use App\\Models\\PurchaseReceipt;\nuse App\\Models\\Store;
use App\\Services\\Accounting\\JournalPostingService;
use App\\Support\\DecimalAmount;
use Illuminate\\Validation\\ValidationException;
use RuntimeException;

final class GoodsReceiptAccountingService
{
    public function __construct(private readonly JournalPostingService $journals) {}

    public function postReceipt(PurchaseReceipt $receipt, PurchaseOrder $order, int $actorId): AccountingJournal
    {
        $existing = AccountingJournal::query()
            ->where('source_type', 'purchase_receipt')
            ->where('source_id', $receipt->id)
            ->first();
        if ($existing) {
            if ($existing->status !== 'posted') {
                $this->journals->post($existing, $actorId);
            }
            return $existing->fresh(['lines', 'period']);
        }

        $mapping = InventoryAccountMapping::query()
            ->where('store_id', $receipt->store_id)
            ->with(['inventoryAccount', 'grniAccount'])
            ->first();

        if (! $mapping) {
            throw ValidationException::withMessages(['accounting' => 'برای این فروشگاه حساب موجودی کالا و حساب کالای دریافت‌شده/فاکتورنشده (GRNI) را در تنظیمات حسابداری تعریف کنید.']);
        }

        foreach ([$mapping->inventoryAccount, $mapping->grniAccount] as $account) {
            if (! $account || ! $account->is_active || ! $account->allows_posting) {
                throw ValidationException::withMessages(['accounting' => 'حساب‌های نگاشت‌شده موجودی و GRNI باید فعال و قابل ثبت باشند.']);
            }
        }
        if ($mapping->inventory_account_id === $mapping->grni_account_id) {
            throw ValidationException::withMessages(['accounting' => 'حساب موجودی و GRNI باید دو حساب مستقل باشند.']);
        }

        $date = $receipt->received_at->toDateString();
        $period = AccountingPeriod::query()
            ->where('status', 'open')
            ->whereDate('starts_on', '<=', $date)
            ->whereDate('ends_on', '>=', $date)
            ->with('fiscalYear')
            ->first();

        if (! $period || ! $period->fiscalYear || $period->fiscalYear->status !== 'open') {
            throw ValidationException::withMessages(['accounting' => 'برای تاریخ رسید کالا دوره مالی باز تعریف نشده است.']);
        }

        $baseCurrency = strtoupper((string) $order->base_currency_code);
        $currency = strtoupper((string) $order->currency_code);
        $yearCurrency = strtoupper((string) $period->fiscalYear->base_currency_code);
        if ($baseCurrency === '' || $yearCurrency !== $baseCurrency) {
            throw ValidationException::withMessages(['accounting' => 'ارز پایه سفارش خرید با ارز پایه سال مالی یکسان نیست.']);
        }

        $transactionTotal = '0.000000000';
        $baseTotal = '0.000000000';
        foreach ($receipt->lines()->get() as $receiptLine) {
            $orderLine = $order->lines()->whereKey($receiptLine->purchase_order_line_id)->first();
            if (! $orderLine || $receiptLine->base_line_value === null) {
                throw new RuntimeException('Receipt valuation snapshots are incomplete; accounting posting was stopped.');
            }
            $lineTransactionValue = DecimalAmount::multiply(
                DecimalAmount::normalize((string) $orderLine->unit_cost, 9),
                (string) $receiptLine->received_quantity,
                9
            );
            $transactionTotal = DecimalAmount::add($transactionTotal, $lineTransactionValue, 9);
            $baseTotal = DecimalAmount::add($baseTotal, (string) $receiptLine->base_line_value, 9);
        }

        if (DecimalAmount::compare($transactionTotal, '0') <= 0 || DecimalAmount::compare($baseTotal, '0') <= 0) {
            throw ValidationException::withMessages(['accounting' => 'مبلغ رسید کالا برای ثبت حسابداری باید مثبت باشد.']);
        }

        $rate = DecimalAmount::normalize((string) $order->exchange_rate_to_base, 12);
        $vendorProfileId = Store::query()->whereKey($receipt->store_id)->value('vendor_profile_id');
        $journal = $this->journals->createDraft([
            'fiscal_year_id' => $period->fiscal_year_id,
            'period_id' => $period->id,
            'journal_number' => 'GRN-'.$receipt->id,
            'document_date' => $date,
            'accounting_date' => $date,
            'source_type' => 'purchase_receipt',
            'source_id' => $receipt->id,
            'description' => 'Goods receipt '.$receipt->reference.' / PO '.$order->reference,
            'created_by' => $actorId,
        ], [
            [
                'account_id' => $mapping->inventory_account_id,
                'currency_code' => $currency,
                'debit' => $transactionTotal,
                'credit' => '0',
                'base_debit' => $baseTotal,
                'base_credit' => '0',
                'exchange_rate' => $rate,
                'description' => 'Inventory received '.$receipt->reference,
                'party_type' => 'vendor',
                'party_id' => $vendorProfileId,
            ],
            [
                'account_id' => $mapping->grni_account_id,
                'currency_code' => $currency,
                'debit' => '0',
                'credit' => $transactionTotal,
                'base_debit' => '0',
                'base_credit' => $baseTotal,
                'exchange_rate' => $rate,
                'description' => 'Goods received not invoiced '.$receipt->reference,
                'party_type' => 'vendor',
                'party_id' => $vendorProfileId,
            ],
        ]);

        return $this->journals->post($journal, $actorId);
    }
}
