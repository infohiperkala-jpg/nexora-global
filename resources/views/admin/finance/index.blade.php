<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>عملیات مالی — NEXORA GLOBAL</title>
<link rel="stylesheet" href="{{ asset('css/admin/finance.css') }}"><link rel="stylesheet" href="{{ asset('css/admin/digital-archive.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / عملیات مالی</strong> · <a style="color:white" href="{{ route('admin.dashboard') }}">داشبورد</a><button type="button" class="nx-theme-toggle" data-theme-toggle>تغییر پوسته</button></header><main>
<h1>عملیات مالی</h1><p class="muted">تنظیم کمیسیون، بررسی درخواست برداشت و گردش‌های قطعی دفتر کل. هیچ درگاه پرداختی از این صفحه فعال یا فراخوانی نمی‌شود.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<section class="panel"><h2>کمیسیون پلتفرم</h2><p>نرخ پیش‌فرض فعلی: {{ number_format(($platformRule?->commission_bps ?? 1000)/100,2) }}%</p>
<form method="post" action="{{ route('admin.finance.commissions.store') }}">@csrf
<label>نرخ اختصاصی فروشنده (برای استفاده از پیش‌فرض خالی بگذارید) <select name="vendor_profile_id"><option value="">پیش‌فرض پلتفرم</option>@foreach($vendors as $vendor)<option value="{{ $vendor->id }}">{{ $vendor->business_name }}</option>@endforeach</select></label>
<label>درصد کمیسیون <input name="commission_percent" type="number" min="0" max="100" step="0.01" required value="{{ number_format(($platformRule?->commission_bps ?? 1000)/100,2,'.','') }}"></label>
<label>تاریخ شروع اجرا <input name="effective_from" type="datetime-local"></label><button type="submit">ذخیره قانون</button></form>
<p class="muted">قوانین به‌صورت واحد پایه ذخیره می‌شوند. چرخه فعلی سفارش هنوز درآمد فروشنده را ثبت نمی‌کند؛ بنابراین تغییر این قانون مانده حسابی ایجاد یا اصلاح نمی‌کند.</p>
<h3>نرخ‌های اختصاصی فروشندگان</h3><table><thead><tr><th>فروشنده</th><th>نرخ</th><th>زمان اجرا</th></tr></thead><tbody>@forelse($vendorRules as $rule)<tr><td>{{ $rule->vendorProfile?->business_name ?? 'فروشنده حذف‌شده' }}</td><td>{{ number_format($rule->commission_bps/100,2) }}%</td><td>{{ $rule->effective_from?->format('Y-m-d H:i') ?? 'بلافاصله' }}</td></tr>@empty<tr><td colspan="3">نرخ اختصاصی برای فروشنده‌ای ثبت نشده است.</td></tr>@endforelse</tbody></table>{{ $vendorRules->links() }}</section>
<section class="panel"><h2>درخواست‌های برداشت</h2><div style="overflow-x:auto"><table><thead><tr><th>درخواست</th><th>فروشنده</th><th>مبلغ</th><th>وضعیت</th><th>تاریخ ثبت</th><th>عملیات</tr></thead><tbody>
@forelse($withdrawals as $item)<tr><td>{{ $item->request_number }}<br><small>{{ $item->vendor_note }}</small><details><summary>اسناد ({{ $withdrawalDocuments->get($item->id,collect())->count() }})</summary>@include('admin.documents._attachment',['entityType'=>'vendor_withdrawal','entityId'=>$item->id,'attachedDocuments'=>$withdrawalDocuments->get($item->id,collect()),'folders'=>collect()])</details></td><td>{{ $item->vendorProfile?->business_name }}</td><td>{{ $item->currency_code }} {{ $item->amount }}</td><td>{{ $item->status }}</td><td>{{ $item->created_at?->format('Y-m-d H:i') }}</td><td>
@if($item->status === 'requested')
<form method="post" action="{{ route('admin.finance.withdrawals.review',$item) }}">@csrf<input type="hidden" name="decision" value="approve"><input name="admin_note" maxlength="500" placeholder="یادداشت"><button>تأیید</button></form>
<form method="post" action="{{ route('admin.finance.withdrawals.review',$item) }}">@csrf<input type="hidden" name="decision" value="reject"><input name="admin_note" maxlength="500" placeholder="دلیل"><button class="danger">رد</button></form>
@elseif($item->status === 'approved')
<form method="post" enctype="multipart/form-data" action="{{ route('admin.finance.withdrawals.paid',$item) }}">@csrf<input name="payout_reference" required minlength="4" maxlength="190" placeholder="شناسه پرداخت خارجی"><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt"><button>ثبت پرداخت و مدرک بانکی</button></form>
@else
{{ $item->payout_reference ?? $item->admin_note ?? '—' }}
@endif
</td></tr>@empty<tr><td colspan="6">درخواستی ثبت نشده است.</td></tr>@endforelse</tbody></table></div>{{ $withdrawals->links() }}</section>
<section class="panel"><h2>تراکنش‌های اخیر دفتر کل</h2><div style="overflow-x:auto"><table><thead><tr><th>شماره</th><th>شرح</th><th>تاریخ ثبت قطعی<th>ردیف‌ها</th></tr></thead><tbody>
@forelse($transactions as $transaction)<tr><td>{{ $transaction->transaction_number }}</td><td>{{ $transaction->description }}</td><td>{{ $transaction->posted_at?->format('Y-m-d H:i') }}</td><td>@foreach($transaction->entries as $entry)<div>{{ $entry->account?->code }} · {{ $entry->vendorProfile?->business_name ?? 'Platform' }} · {{ $entry->currency_code }} D {{ $entry->debit }} / C {{ $entry->credit }}</div>@endforeach</td></tr>@empty<tr><td colspan="4">تراکنش قطعی‌شده‌ای در دفتر کل وجود ندارد.</td></tr>@endforelse</tbody></table></div></section>
</main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>
