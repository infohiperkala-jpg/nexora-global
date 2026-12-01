<?php

declare(strict_types=1);

namespace App\Services\Invoices;

use App\Models\InvoiceProfile;
use App\Models\Order;
use App\Models\SalesInvoice;
use App\Support\DecimalAmount;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SalesInvoiceService
{
    public function createFromOrder(Order $order, int $storeId, string $type, int $actorId, ?string $validUntil = null): SalesInvoice
    {
        if (! in_array($type, ['proforma', 'official', 'informal'], true)) {
            throw ValidationException::withMessages(['document_type' => 'نوع سند انتخاب‌شده معتبر نیست.']);
        }

        return DB::transaction(function () use ($order, $storeId, $type, $actorId, $validUntil): SalesInvoice {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->with('user')->firstOrFail();
            $existing = SalesInvoice::query()
                ->where('store_id', $storeId)
                ->where('order_id', $lockedOrder->id)
                ->where('document_type', $type)
                ->first();
            if ($existing) {
                return $existing->load('lines');
            }

            $items = $lockedOrder->items()->where('store_id', $storeId)->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'این سفارش برای فروشگاه انتخاب‌شده قلمی ندارد.']);
            }

            $profile = InvoiceProfile::query()->where('store_id', $storeId)->first();
            $subtotal = '0.000000000';
            foreach ($items as $item) {
                $subtotal = DecimalAmount::add($subtotal, (string) $item->line_total, 9);
            }

            $invoice = SalesInvoice::query()->create([
                'store_id' => $storeId,
                'order_id' => $lockedOrder->id,
                'customer_id' => $lockedOrder->user_id,
                'document_type' => $type,
                'status' => 'draft',
                'currency_code' => strtoupper($lockedOrder->currency_code),
                'buyer_name' => $lockedOrder->user?->name ?? 'Customer',
                'buyer_email' => $lockedOrder->user?->email,
                'seller_legal_name' => $profile?->legal_name,
                'seller_tax_number' => $profile?->tax_number,
                'seller_country_code' => $profile?->country_code,
                'seller_address' => $profile?->registered_address,
                'subtotal' => $subtotal,
                'tax_total' => '0.000000000',
                'grand_total' => $subtotal,
                'tax_status' => 'tax_not_assessed',
                'valid_until' => $type === 'proforma' ? $validUntil : null,
                'created_by' => $actorId,
            ]);

            foreach ($items as $item) {
                $invoice->lines()->create([
                    'order_item_id' => $item->id,
                    'description' => $item->product_name,
                    'sku' => $item->sku,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_subtotal' => $item->line_total,
                    'tax_rate' => null,
                    'tax_amount' => '0.000000000',
                    'line_total' => $item->line_total,
                ]);
            }

            return $invoice->load('lines');
        }, 3);
    }

    public function issue(SalesInvoice $invoice, int $actorId): SalesInvoice
    {
        return DB::transaction(function () use ($invoice, $actorId): SalesInvoice {
            $locked = SalesInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['invoice' => 'فقط پیش‌نویس قابل صدور است.']);
            }

            $profile = InvoiceProfile::query()->where('store_id', $locked->store_id)->lockForUpdate()->first();
            if ($locked->document_type === 'official') {
                if (! $profile || ! $profile->official_enabled || ! $profile->country_code || ! $profile->legal_name || ! $profile->tax_number || ! $profile->registered_address || ! $profile->tax_regime_reference) {
                    throw ValidationException::withMessages(['invoice' => 'برای صدور فاکتور رسمی، پروفایل قانونی کشور، نام حقوقی، شناسه مالیاتی، نشانی ثبت‌شده و مرجع رژیم مالیاتی باید تکمیل و توسط مدیریت فعال شود.']);
                }
                $locked->forceFill([
                    'seller_legal_name' => $profile->legal_name,
                    'seller_tax_number' => $profile->tax_number,
                    'seller_country_code' => $profile->country_code,
                    'seller_address' => $profile->registered_address,
                ]);
            }

            if (! $profile) {
                throw ValidationException::withMessages(['invoice' => 'ابتدا پروفایل صدور اسناد فروشگاه را ایجاد کنید.']);
            }

            $number = (int) $profile->next_invoice_number;
            $prefix = trim($profile->invoice_prefix) ?: 'INV';
            $typeCode = match ($locked->document_type) {
                'proforma' => 'PI',
                'official' => 'INV',
                default => 'NI',
            };
            $locked->invoice_number = $prefix.'-'.$typeCode.'-'.str_pad((string) $number, 8, '0', STR_PAD_LEFT);
            $locked->status = 'issued';
            $locked->issue_date = now()->toDateString();
            $locked->issued_at = now();
            $locked->issued_by = $actorId;
            $profile->next_invoice_number = $number + 1;
            $profile->save();
            $locked->save();

            return $locked->fresh('lines');
        }, 3);
    }

    public function void(SalesInvoice $invoice, int $actorId, string $reason): SalesInvoice
    {
        return DB::transaction(function () use ($invoice, $actorId, $reason): SalesInvoice {
            $locked = SalesInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'issued' || trim($reason) === '') {
                throw ValidationException::withMessages(['invoice' => 'فقط سند صادرشده با ذکر دلیل قابل ابطال است.']);
            }
            $locked->forceFill(['status' => 'void', 'void_reason' => $reason, 'voided_by' => $actorId, 'voided_at' => now()])->save();

            return $locked->fresh('lines');
        }, 3);
    }
}
