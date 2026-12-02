<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa', 'ar', 'he', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>NEXORA GLOBAL — درخواست‌های اصلاح موجودی</title>
<link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}"><link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}">
<style>
.adjust-wrap{max-width:1500px;margin:auto;padding:28px 20px}.adjust-panel{background:var(--surface,#fff);border:1px solid var(--border,#ddd);border-radius:16px;padding:18px;margin:18px 0}.adjust-table{width:100%;border-collapse:collapse;min-width:1050px}.adjust-table th,.adjust-table td{padding:13px;border-bottom:1px solid var(--border,#ddd);text-align:start;vertical-align:top}.adjust-muted{color:var(--muted,#777)}.adjust-actions{display:grid;gap:8px;min-width:190px}.adjust-actions textarea{width:100%;min-height:65px}.adjust-status{font-weight:700}.adjust-status.pending{color:#b7791f}.adjust-status.applied{color:#16804a}.adjust-status.rejected{color:#b42318}@media(max-width:700px){.adjust-wrap{padding:16px 10px}}
</style></head>
<body>
<header style="padding:18px 24px;display:flex;justify-content:space-between"><strong>NEXORA GLOBAL / کنترل موجودی</strong><span><a href="{{ route('admin.dashboard') }}">داشبورد مدیریت</a> <button type="button" data-theme-toggle>تغییر پوسته</button></span></header>
<main class="adjust-wrap">
<h1>درخواست‌های اصلاح موجودی</h1>
<p class="adjust-muted">هر اصلاح پس از تأیید مدیر در موجودی محصول، گونه و دفتر گردش انبار ثبت می‌شود. رد درخواست هیچ تغییری در موجودی ایجاد نمی‌کند.</p>
@if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
@if($errors->any())<div class="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="adjust-panel"><div style="overflow-x:auto"><table class="adjust-table">
<thead><tr><th>وضعیت</th><th>فروشگاه / انبار</th><th>محصول / گونه</th><th>موجودی فعلی زمان درخواست</th><th>مقدار پیشنهادی</th><th>علت و مدرک</th><th>درخواست‌دهنده / بررسی‌کننده</th><th>تصمیم مدیر</th></tr></thead>
<tbody>
@forelse($requests as $adjustment)
<tr>
<td><span class="adjust-status {{ $adjustment->status }}">{{ ['pending'=>'در انتظار بررسی','applied'=>'تأیید و اعمال‌شده','rejected'=>'ردشده'][$adjustment->status] ?? $adjustment->status }}</span><small class="adjust-muted" style="display:block">{{ $adjustment->created_at?->format('Y-m-d H:i') }}</small></td>
<td>{{ $adjustment->store->name }}<small style="display:block">{{ $adjustment->warehouse->name }}</small></td>
<td>{{ $adjustment->product->name }} @if($adjustment->variant)<small style="display:block">{{ $adjustment->variant->name }} · {{ $adjustment->variant->sku }}</small>@endif</td>
<td>{{ number_format($adjustment->expected_quantity) }}</td>
<td><strong>{{ number_format($adjustment->requested_quantity) }}</strong><small style="display:block">{{ $adjustment->requested_quantity - $adjustment->expected_quantity > 0 ? '+' : '' }}{{ number_format($adjustment->requested_quantity - $adjustment->expected_quantity) }}</small></td>
<td>{{ $adjustment->reason }}@if($adjustment->evidence_path)<a style="display:block" href="{{ route('admin.inventory-adjustments.evidence',$adjustment) }}">مشاهده مدرک پیوست</a>@endif</td>
<td>{{ $adjustment->requester->name }} @if($adjustment->reviewer)<small style="display:block">بررسی: {{ $adjustment->reviewer->name }}</small>@endif</td>
<td>
@if($adjustment->status === 'pending')
<div class="adjust-actions">
<form method="post" action="{{ route('admin.inventory-adjustments.approve',$adjustment) }}">@csrf<label>یادداشت تأیید<textarea name="review_note" maxlength="3000"></textarea></label><button type="submit">تأیید و ثبت سند اصلاحی</button></form>
<form method="post" action="{{ route('admin.inventory-adjustments.reject',$adjustment) }}">@csrf<label>علت رد <textarea name="review_note" minlength="5" maxlength="3000" required></textarea></label><button type="submit">رد درخواست</button></form>
</div>
@else
@if($adjustment->accountingJournal)<small style="display:block">سند حسابداری: {{ $adjustment->accountingJournal->journal_number }} ({{ $adjustment->accountingJournal->status === 'draft' ? 'پیش‌نویس؛ نیازمند ثبت قطعی' : $adjustment->accountingJournal->status }}) · <a href="{{ route('admin.accounting.index') }}">دفتر حسابداری</a></small>@endif
{{ $adjustment->review_note ?: '—' }}<small class="adjust-muted" style="display:block">{{ $adjustment->reviewed_at?->format('Y-m-d H:i') }}</small>
@endif
</td>
</tr>
@empty<tr><td colspan="8">درخواستی ثبت نشده است.</td></tr>@endforelse
</tbody></table></div>{{ $requests->links() }}</section>
</main><script src="{{ asset('js/nexora-theme.js') }}" defer></script></body></html>
