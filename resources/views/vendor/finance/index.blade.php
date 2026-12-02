<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>امور مالی فروشنده — NEXORA GLOBAL</title>
<link rel="stylesheet" href="{{ asset('css/vendor/finance.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / امور مالی فروشنده</strong> · <a style="color:white" href="{{ route('vendor.products.index') }}">محصولات</a><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header><main>
<h1>امور مالی و برداشت وجه</h1><p class="muted">مانده‌ها فقط بر اساس ثبت‌های قطعی دفتر کل محاسبه می‌شوند. درخواست‌های برداشت در انتظار و تأییدشده از مبلغ قابل برداشت کسر می‌شوند.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<div class="grid">@foreach($currencies as $currency)<section class="panel"><div class="muted">{{ $currency->code }} مانده دفتر کل</div><h2>{{ $balances[$currency->code]['ledger'] }}</h2><div class="muted">موجودی قابل برداشت: {{ $balances[$currency->code]['available'] }}</div></section>@endforeach</div>
<section class="panel"><h2>درخواست برداشت وجه</h2><form method="post" enctype="multipart/form-data" action="{{ route('vendor.finance.withdrawals.store') }}">@csrf
<p><label>مبلغ<br><input name="amount" required inputmode="decimal" pattern="[0-9]+([.][0-9]{1,9})?" placeholder="0.00" value="{{ old('amount') }}"></label></p>
<p><label>ارز<br><select name="currency_code" required>@foreach($currencies as $currency)<option value="{{ $currency->code }}">{{ $currency->code }}</option>@endforeach</select></label></p>
<p><label>یادداشت (اختیاری)<br><input name="vendor_note" maxlength="500" value="{{ old('vendor_note') }}"></label></p>
<p><label>سند پشتیبان / اطلاعات بانکی (اختیاری)<br><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt"></label></p>
<button type="submit">ثبت درخواست</button></form>
@error('amount')<p>{{ $message }}</p>@enderror</section>
<section class="panel"><h2>سوابق برداشت وجه</h2><div style="overflow-x:auto"><table><thead><tr><th>درخواست</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ ثبت</th><th>شناسه پیگیری</th></tr></thead><tbody>
@forelse($requests as $item)<tr><td>{{ $item->request_number }}</td><td>{{ $item->currency_code }} {{ $item->amount }}</td><td>{{ ['pending'=>'در انتظار','approved'=>'تأییدشده','rejected'=>'ردشده','processing'=>'در حال پردازش','paid'=>'پرداخت‌شده','failed'=>'ناموفق'][$item->status] ?? $item->status }}</td><td>{{ $item->created_at?->format('Y-m-d H:i') }}</td><td>{{ $item->payout_reference ?? '—' }}@foreach($withdrawalDocuments->get($item->id,collect()) as $doc)<div><a href="{{ route('account.documents.download',$doc->id) }}">{{ $doc->title }} — {{ $doc->original_name }}</a></div>@endforeach</td></tr>@empty<tr><td colspan="5">هنوز درخواست برداشتی ثبت نشده است.</td></tr>@endforelse
</tbody></table></div>{{ $requests->links() }}</section></main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>
