<!doctype html>
<html lang="fa" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>فاکتورها | NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/admin/invoices.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / اسناد فروش</strong><span><a href="{{ route('admin.dashboard') }}">مدیریت</a> <button class="theme-toggle" type="button" data-theme-toggle aria-pressed="false"><span data-theme-label>حالت تیره</span></button></span></header><main>
<h1>پیش‌فاکتور و فاکتور فروش</h1>
<p class="muted">اسناد صادرشده قفل می‌شوند؛ اصلاح سند صادرشده از مسیر ابطال مستند انجام می‌شود. مالیات به‌صورت خودکار حدس زده نمی‌شود.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
@if($errors->any())<section class="panel"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></section>@endif
<section class="panel"><h2>پروفایل قانونی و شماره‌گذاری فروشگاه</h2>
<form method="post" action="{{ route('admin.invoices.profiles.store') }}">@csrf
<div class="grid">
<label>فروشگاه<select name="store_id" required>@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->name }} — {{ $store->vendorProfile?->business_name }}</option>@endforeach</select></label>
<label>کشور (ISO دو حرفی)<input name="country_code" maxlength="2" placeholder="DE"></label>
<label>نام حقوقی فروشنده<input name="legal_name" maxlength="190"></label>
<label>شناسه مالیاتی<input name="tax_number" maxlength="100"></label>
<label>پیشوند شماره فاکتور<input name="invoice_prefix" maxlength="24" value="NEXORA" required></label>
<label>مرجع رژیم/قانون مالیاتی<input name="tax_regime_reference" maxlength="120" placeholder="مرجع تأییدشده کشور"></label>
<label class="wide">نشانی ثبت‌شده<textarea name="registered_address" rows="2"></textarea></label>
<label class="check"><input type="checkbox" name="official_enabled" value="1"> فعال‌سازی صدور فاکتور رسمی پس از بررسی مدارک</label>
</div><button>ذخیره پروفایل</button></form>
<table><thead><tr><th>فروشگاه</th><th>کشور</th><th>نام حقوقی</th><th>شناسه مالیاتی</th><th>فاکتور رسمی</th><th>شماره بعدی</th></tr></thead><tbody>
@forelse($profiles as $profile)<tr><td>{{ $profile->store?->name }}</td><td>{{ $profile->country_code ?? '—' }}</td><td>{{ $profile->legal_name ?? '—' }}</td><td>{{ $profile->tax_number ?? '—' }}</td><td>{{ $profile->official_enabled ? 'فعال' : 'غیرفعال' }}</td><td>{{ $profile->next_invoice_number }}</td></tr>@empty<tr><td colspan="6">پروفایلی ثبت نشده است.</td></tr>@endforelse
</tbody></table></section>
<section class="panel"><h2>ساخت سند از سفارش</h2>
<form method="post" action="{{ route('admin.invoices.store') }}">@csrf
<div class="grid">
<label>سفارش<select name="order_id" required>@foreach($orders as $order)<option value="{{ $order->id }}">#{{ $order->order_number }} — {{ $order->user?->name }} — {{ $order->currency_code }} {{ $order->grand_total }}</option>@endforeach</select></label>
<label>فروشگاه<select name="store_id" required>@foreach($stores as $store)<option value="{{ $store->id }}">{{ $store->name }}</option>@endforeach</select></label>
<label>نوع سند<select name="document_type" required><option value="proforma">پیش‌فاکتور</option><option value="official">فاکتور رسمی</option><option value="informal">فاکتور غیررسمی</option></select></label>
<label>اعتبار پیش‌فاکتور تا<input type="date" name="valid_until"></label>
</div><button>ایجاد پیش‌نویس</button></form>
</section>
<section class="panel"><h2>فهرست اسناد</h2><table><thead><tr><th>شماره</th><th>نوع</th><th>سفارش</th><th>فروشگاه</th><th>خریدار</th><th>مبلغ</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
@forelse($invoices as $invoice)<tr><td>{{ $invoice->invoice_number ?? 'پیش‌نویس #'.$invoice->id }}</td><td>{{ ['proforma'=>'پیش‌فاکتور','official'=>'رسمی','informal'=>'غیررسمی'][$invoice->document_type] ?? $invoice->document_type }}</td><td>{{ $invoice->order?->order_number ?? '—' }}</td><td>{{ $invoice->store?->name }}</td><td>{{ $invoice->buyer_name }}</td><td>{{ $invoice->currency_code }} {{ $invoice->grand_total }}</td><td>{{ ['draft'=>'پیش‌نویس','issued'=>'صادرشده','void'=>'باطل‌شده'][$invoice->status] ?? $invoice->status }} · {{ ['not_applicable'=>'اعمال نمی‌شود','pending'=>'در انتظار بررسی','blocked'=>'مسدود','verified'=>'تأییدشده','calculated'=>'محاسبه‌شده'][$invoice->tax_status] ?? $invoice->tax_status }}</td><td>
@if($invoice->status === 'draft')<form method="post" action="{{ route('admin.invoices.issue', $invoice) }}">@csrf<button>صدور سند</button></form>@elseif($invoice->status === 'issued')<form method="post" action="{{ route('admin.invoices.void', $invoice) }}">@csrf<label>دلیل ابطال<input name="reason" minlength="5" required></label><button class="danger">ابطال با سابقه</button></form>@else{{ $invoice->void_reason ?? '—' }}@endif
</td></tr>@empty<tr><td colspan="8">سندی ثبت نشده است.</td></tr>@endforelse
</tbody></table></section>
</main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>
