<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ['fa','ar','he','ur'], true) ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>دفتر کل — NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/admin/accounting.css') }}">
</head>
<body><header><strong>NEXORA GLOBAL / دفتر کل</strong> · <a style="color:white" href="{{ route('admin.accounting.index') }}">حسابداری</a> · <a style="color:white" href="{{ route('admin.dashboard') }}">داشبورد</a></header><main>
<h1>{{ isset($party_label) ? 'دفتر معین — گردش طرف حساب' : 'دفتر کل — گردش حساب' }}</h1>@isset($party_label)<p class="muted">طرف حساب: {{ $party_label }} · {{ strtoupper($party_type) }} #{{ $party_id }}</p>@endisset<p class="muted">فقط اسناد قطعی‌شده نمایش داده می‌شوند. مانده اول دوره و مانده جاری بر اساس مقادیر اعشاری دقیق ارز پایه محاسبه می‌شوند؛ ارز اصلی تراکنش و نرخ تبدیل ثبت‌شده نیز قابل مشاهده است.</p>
<section class="panel"><form method="get" action="{{ isset($party_label) ? route('admin.accounting.subsidiary-ledger') : route('admin.accounting.general-ledger') }}">@isset($party_label)<input type="hidden" name="party_type" value="{{ $party_type }}"><input type="hidden" name="party_id" value="{{ $party_id }}">@endisset<div class="grid">
<label>حساب ثبت<select name="account_id" required>@foreach($accounts as $item)<option value="{{ $item->id }}" @selected($item->id === $account->id)>{{ $item->code }} — {{ $item->name }}</option>@endforeach</select></label>
<label>از تاریخ<input type="date" name="from" value="{{ $from }}"></label><label>تا تاریخ<input type="date" name="to" value="{{ $to }}"></label>
</div><button type="submit">نمایش دفتر کل</button></form></section>
<section class="panel"><h2>{{ $account->code }} — {{ $account->name }}</h2><p class="muted">طبقه: {{ $account->account_class }} · ماهیت مانده: {{ $account->normal_balance }} · بازه زمانی: {{ $from ?: 'ابتدای دوره' }} to {{ $to ?: 'آخرین ثبت قطعی' }}</p>
<div class="summary">
<div class="tile"><small>مانده اول دوره</small><div class="amount"><strong>{{ $opening_balance }}</strong> {{ $opening_side === 'balanced' ? '' : strtoupper($opening_side) }}</div><small>Dr {{ $opening_debit }} / Cr {{ $opening_credit }}</small></div>
<div class="tile"><small>بدهکار دوره</small><div class="amount"><strong>{{ $period_debit }}</strong></div></div>
<div class="tile"><small>بستانکار دوره</small><div class="amount"><strong>{{ $period_credit }}</strong></div></div>
<div class="tile"><small>مانده پایان دوره</small><div class="amount"><strong>{{ $closing_balance }}</strong> {{ $closing_side === 'balanced' ? '' : strtoupper($closing_side) }}</div></div>
</div>
<div class="scroll"><table><thead><tr><th>تاریخ</th><th>سند</th><th>شرح<th>ارز</th><th>بدهکار</th><th>بستانکار</th><th>بدهکار ارز پایه</th><th>بستانکار ارز پایه</th><th>نرخ</th><th>مانده جاری</th><th>اسناد</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->accounting_date }}</td><td>{{ $row->journal_number }}</td><td>{{ $row->line_description ?: $row->journal_description }}</td><td>{{ $row->currency_code }}</td><td class="amount">{{ $row->debit }}</td><td class="amount">{{ $row->credit }}</td><td class="amount">{{ $row->base_debit }}</td><td class="amount">{{ $row->base_credit }}</td><td class="amount">{{ $row->exchange_rate }}</td><td class="amount">{{ $row->running_balance }} {{ $row->running_balance_side === 'balanced' ? '' : strtoupper($row->running_balance_side) }}</td><td><details><summary>پیوست / مشاهده</summary>@include('admin.documents._attachment', ['entityType' => 'accounting_journal', 'entityId' => $row->journal_id, 'attachedDocuments' => $journalDocuments->get($row->journal_id, collect()), 'folders' => collect()])</details></td></tr>@empty<tr><td colspan="11">در این حساب و بازه زمانی، ردیف سند قطعی‌شده‌ای یافت نشد.</td></tr>@endforelse
</tbody></table></div></section>
</main></body></html>
