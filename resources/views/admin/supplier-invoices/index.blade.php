<!doctype html>
<html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>فاکتورهای تأمین‌کنندگان | NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/admin/supplier-invoices.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / حسابداری خرید</strong><nav><a href="{{ route('admin.supplier-payments.index') }}">پرداختنی تأمین‌کنندگان</a> · <a href="{{ route('admin.accounting.index') }}">حسابداری</a></nav></header><main>
<h1>فاکتورهای تأمین‌کنندگان</h1>
<p class="muted">ابتدا فاکتور توسط فروشنده ثبت می‌شود؛ سپس مدیریت آن را با رسیدهای قطعی انبار تطبیق می‌دهد و ثبت حسابداری را انجام می‌دهد. مالیات غیرصفر تا زمان تنظیم حساب و قواعد مالیاتی مسدود است.</p>
@if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<section class="panel"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel"><div class="table-wrap"><table><thead><tr><th>شماره فاکتور</th><th>تأمین‌کننده / سفارش</th><th>اقلام فاکتور</th><th>مبلغ</th><th>تطبیق GRNI</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
@forelse($invoices as $invoice)<tr>
<td>{{ $invoice->supplier_invoice_number }}<small>{{ $invoice->invoice_date?->format('Y-m-d') }} · سررسید: {{ $invoice->due_date?->format('Y-m-d') ?? '—' }}</small></td>
<td>{{ $invoice->supplier?->name }}<small>PO: {{ $invoice->purchaseOrder?->reference }} · {{ $invoice->currency_code }} · FX {{ $invoice->exchange_rate_to_base }}</small></td>
<td>@foreach($invoice->lines as $line)<small>{{ $line->purchaseOrderLine?->product?->name }} · {{ $line->invoiced_quantity }} × {{ $line->unit_cost }}</small>@endforeach</td>
<td>{{ $invoice->currency_code }} {{ $invoice->grand_total }}<small>Tax: {{ $invoice->tax_total }} ({{ $invoice->tax_status }})</small></td>
<td>{{ $invoice->matched_grni_base_total ?? '—' }}<small>Invoice base: {{ $invoice->invoice_base_total ?? '—' }} · Variance: {{ $invoice->price_variance_base_total ?? '—' }}</small></td>
<td>{{ $invoice->status }}</td><td>
@if($invoice->status === 'draft')<form method="post" action="{{ route('admin.supplier-invoices.match',$invoice) }}">@csrf<button>تطبیق با رسیدها</button></form>
@elseif($invoice->status === 'matched')<form method="post" action="{{ route('admin.supplier-invoices.post',$invoice) }}">@csrf<button>ثبت در حساب پرداختنی</button></form>
@elseif($invoice->status === 'posted')<a href="{{ route('admin.accounting.index') }}">سند حسابداری #{{ $invoice->accounting_journal_id }}</a>@endif
</td></tr>
@empty<tr><td colspan="7">فاکتور تأمین‌کننده‌ای ثبت نشده است.</td></tr>@endforelse
</tbody></table></div></section></main></body></html>
