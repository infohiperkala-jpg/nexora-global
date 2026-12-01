<!doctype html>
<html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>پرداختنی تأمین‌کنندگان | NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/admin/supplier-payments.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / خزانه‌داری خرید</strong><a href="{{ route('admin.supplier-invoices.index') }}">فاکتورهای تأمین‌کننده</a></header><main>
<h1>پرداختنی تأمین‌کنندگان</h1>
<p class="muted">پرداخت‌ها به‌صورت دستی و با مرجع بانکی ثبت می‌شوند؛ ثبت پرداخت، سند بدهکار حساب پرداختنی و بستانکار حساب بانکی را قطعی می‌کند. اتصال بانکی خودکار فعال نیست. برای جلوگیری از ثبت سود/زیان ارزی، ارز و نرخ باید دقیقاً با snapshot فاکتور یکسان باشد.</p>
@if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<section class="panel"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel"><h2>ثبت پرداخت فاکتور</h2><form method="post" action="{{ route('admin.supplier-payments.store') }}">@csrf
<label>فاکتور ثبت‌شده<select name="supplier_invoice_id" required>@foreach($invoices as $invoice)@php($paid = $invoice->payments->where('status','posted')->sum('amount'))<option value="{{ $invoice->id }}">{{ $invoice->supplier?->name }} · {{ $invoice->supplier_invoice_number }} · مانده {{ $invoice->currency_code }} {{ number_format((float)$invoice->grand_total - (float)$paid, 2) }} · FX {{ $invoice->exchange_rate_to_base }}</option>@endforeach</select></label>
<label>حساب بانکی / نقدی<select name="bank_account_id" required>@foreach($banks as $bank)<option value="{{ $bank->id }}">{{ $bank->bank_name }} — {{ $bank->account_name }} ({{ $bank->currency_code }} / {{ $bank->accountingAccount?->code }})</option>@endforeach</select></label>
<label>مبلغ پرداخت<input name="amount" type="number" min="0.000000001" step="0.000000001" required></label>
<label>ارز فاکتور<input name="currency_code" maxlength="3" placeholder="USD" required></label>
<label>نرخ تبدیل ثبت‌شده در فاکتور<input name="exchange_rate_to_base" type="number" min="0.000000000001" step="0.000000000001" required></label>
<label>تاریخ پرداخت<input name="payment_date" type="date" value="{{ now()->toDateString() }}" required></label>
<label>روش پرداخت<select name="payment_method"><option value="bank_transfer">انتقال بانکی</option><option value="cash">نقدی</option><option value="cheque">چک</option><option value="other">سایر</option></select></label>
<label>شماره پیگیری / مرجع پرداخت<input name="payment_reference" maxlength="100" required></label>
<button type="submit">ثبت و قطعی‌کردن پرداخت</button></form></section>
<section class="panel"><h2>فاکتورها و وضعیت سررسید</h2><div class="table-wrap"><table><thead><tr><th>فاکتور</th><th>تأمین‌کننده</th><th>سررسید</th><th>مبلغ</th><th>پرداخت‌شده</th><th>مانده</th><th>وضعیت</th><th>سوابق پرداخت</th></tr></thead><tbody>
@forelse($invoices as $invoice)@php($paid = $invoice->payments->where('status','posted')->sum('amount'))@php($remaining = (float)$invoice->grand_total - (float)$paid)<tr><td>{{ $invoice->supplier_invoice_number }}</td><td>{{ $invoice->supplier?->name }}</td><td>{{ $invoice->due_date?->format('Y-m-d') ?? 'بدون سررسید' }}</td><td>{{ $invoice->currency_code }} {{ number_format((float)$invoice->grand_total, 2) }}</td><td>{{ number_format((float)$paid, 2) }}</td><td>{{ number_format($remaining, 2) }}</td><td>@if($remaining <= 0) تسویه‌شده @elseif($invoice->due_date && $invoice->due_date->lt(today())) سررسیدگذشته @else باز @endif</td><td>@foreach($invoice->payments as $payment)<small>{{ $payment->payment_date?->format('Y-m-d') }} · {{ $payment->payment_reference }} · {{ $payment->currency_code }} {{ $payment->amount }} · سند #{{ $payment->accounting_journal_id }}</small>@endforeach</td></tr>@empty<tr><td colspan="8">فاکتور ثبت‌شده‌ای وجود ندارد.</td></tr>@endforelse
</tbody></table></div></section></main></body></html>
