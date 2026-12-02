<!doctype html>
<html lang="fa" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>تطبیق صورت‌حساب تأمین‌کنندگان | NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/admin/supplier-statements.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body>
<header><strong>NEXORA GLOBAL / تطبیق صورت‌حساب تأمین‌کننده</strong><nav><a href="{{ route('admin.supplier-payments.index') }}">پرداخت‌ها</a> · <a href="{{ route('admin.supplier-invoices.index') }}">فاکتورها</a></nav><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header>
<main>
<h1>صورت‌حساب تأمین‌کنندگان</h1>
<p class="muted">هر فاکتور با مبلغ مثبت و هر پرداخت با مبلغ منفی وارد می‌شود. تطبیق فقط بر اساس تأمین‌کننده، شماره مرجع، تاریخ، ارز و مبلغ دقیق انجام می‌شود. تکمیل صورت‌حساب نیازمند تطبیق همه ردیف‌ها و برابری مانده پایانی است.</p>
@if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<section class="panel errors"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel">
<h2>ایجاد صورت‌حساب</h2>
<form method="post" action="{{ route('admin.supplier-statements.store') }}" class="form-grid">@csrf
<label>تأمین‌کننده<select name="supplier_id" required>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }} · {{ $supplier->currency_code }}</option>@endforeach</select></label>
<label>شماره صورت‌حساب<input name="statement_reference" maxlength="100" required></label>
<label>ارز<input name="currency_code" maxlength="3" placeholder="EUR" required></label>
<label>شروع دوره<input type="date" name="period_start" required></label>
<label>پایان دوره<input type="date" name="period_end" required></label>
<label>مانده افتتاحیه<input type="number" step="0.000000001" name="opening_balance" value="0" required></label>
<label>مانده پایانی طبق صورت‌حساب<input type="number" step="0.000000001" name="closing_balance" required></label>
<button type="submit">ایجاد پیش‌نویس</button>
</form>
</section>
<section class="panel">
<h2>ورود فایل CSV تأمین‌کننده</h2>
<p class="muted">حداکثر ۱۰ مگابایت و ۱۰٬۰۰۰ ردیف. فایل در فضای خصوصی ذخیره می‌شود. سرستون‌ها باید دقیقاً این موارد باشند:</p>
<code>transaction_date,entry_type,external_reference,description,signed_amount</code>
<p class="muted">تاریخ با قالب YYYY-MM-DD، نوع invoice یا payment، مبلغ فاکتور مثبت و مبلغ پرداخت منفی باشد. فایل تکراری برای همان تأمین‌کننده دوباره وارد نمی‌شود.</p>
<form method="post" enctype="multipart/form-data" action="{{ route('admin.supplier-statements.import-csv') }}" class="form-grid">@csrf
<label>تأمین‌کننده<select name="supplier_id" required>@foreach($suppliers as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->name }} · {{ $supplier->currency_code }}</option>@endforeach</select></label>
<label>شماره صورت‌حساب<input name="statement_reference" maxlength="100" required></label>
<label>ارز<input name="currency_code" maxlength="3" placeholder="EUR" required></label>
<label>شروع دوره<input type="date" name="period_start" required></label>
<label>پایان دوره<input type="date" name="period_end" required></label>
<label>مانده افتتاحیه<input type="number" step="0.000000001" name="opening_balance" value="0" required></label>
<label>مانده پایانی<input type="number" step="0.000000001" name="closing_balance" required></label>
<label>فایل CSV<input type="file" name="file" accept=".csv,text/csv" required></label>
<button type="submit">اعتبارسنجی و ورود CSV</button>
</form>
</section>
<section class="statement-list">
@forelse($statements as $statement)
<article class="panel">
<div class="statement-head"><div><h2>{{ $statement->supplier?->name }} · {{ $statement->statement_reference }}</h2><p>{{ $statement->period_start->format('Y-m-d') }} تا {{ $statement->period_end->format('Y-m-d') }} · {{ $statement->currency_code }}</p></div><span class="state {{ $statement->status }}">{{ $statement->status === 'completed' ? 'تکمیل و قفل‌شده' : 'پیش‌نویس' }}</span></div>
<div class="balances"><span>افتتاحیه: {{ $statement->opening_balance }}</span><span>پایانی: {{ $statement->closing_balance }}</span><span>ردیف‌ها: {{ $statement->lines->count() }}</span><span>تطبیق‌یافته: {{ $statement->lines->filter(fn($line) => $line->matched_supplier_invoice_id || $line->matched_supplier_invoice_payment_id)->count() }}</span></div>
@if($statement->import)<p class="muted">فایل منبع: <a href="{{ route('admin.supplier-statements.source',$statement) }}">{{ $statement->import->original_name }}</a> · {{ number_format($statement->import->file_size) }} بایت · {{ $statement->import->imported_rows }} ردیف · SHA-256: {{ $statement->import->sha256 }}</p>@endif
@if($statement->status === 'draft')
<form method="post" action="{{ route('admin.supplier-statements.lines.store',$statement) }}" class="line-form">@csrf
<label>نوع ردیف<select name="entry_type"><option value="invoice">فاکتور (+)</option><option value="payment">پرداخت (-)</option></select></label>
<label>تاریخ<input type="date" name="transaction_date" required></label>
<label>شماره مرجع<input name="external_reference" maxlength="100" required></label>
<label>مبلغ امضاشده<input type="number" step="0.000000001" name="signed_amount" required placeholder="+ فاکتور / - پرداخت"></label>
<label>توضیح<input name="description" maxlength="500"></label>
<button type="submit">افزودن ردیف</button>
</form>
@endif
<div class="table-wrap"><table><thead><tr><th>تاریخ</th><th>نوع</th><th>مرجع خارجی</th><th>مبلغ</th><th>تطبیق داخلی</th><th>عملیات</th></tr></thead><tbody>
@forelse($statement->lines as $line)
<tr><td>{{ $line->transaction_date->format('Y-m-d') }}</td><td>{{ $line->entry_type === 'invoice' ? 'فاکتور' : 'پرداخت' }}</td><td>{{ $line->external_reference }}</td><td>{{ $line->signed_amount }}</td>
<td>@if($line->invoice) فاکتور #{{ $line->invoice->supplier_invoice_number }} @elseif($line->payment) حواله {{ $line->payment->payment_reference }} @else تطبیق‌نیافته @endif</td>
<td>@if($statement->status === 'draft' && ! $line->matched_supplier_invoice_id && ! $line->matched_supplier_invoice_payment_id)<form method="post" action="{{ route('admin.supplier-statement-lines.match',$line) }}">@csrf<button type="submit">تطبیق دقیق</button></form>@else <span class="state matched">تطبیق‌شده</span> @endif</td></tr>
@empty<tr><td colspan="6">هنوز ردیفی ثبت نشده است.</td></tr>@endforelse
</tbody></table></div>
@if($statement->status === 'draft')<form method="post" action="{{ route('admin.supplier-statements.complete',$statement) }}" class="complete-form">@csrf<button type="submit">تطبیق نهایی و قفل صورت‌حساب</button></form>@endif
</article>
@empty<section class="panel">صورت‌حسابی ثبت نشده است.</section>@endforelse
</section>
</main>
<script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>