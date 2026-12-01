<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>General ledger — NEXORA GLOBAL</title><link rel="stylesheet" href="{{ asset('css/admin/accounting.css') }}">
</head>
<body><header><strong>NEXORA GLOBAL / General ledger</strong> · <a style="color:white" href="{{ route('admin.accounting.index') }}">Accounting</a> · <a style="color:white" href="{{ route('admin.dashboard') }}">Dashboard</a></header><main>
<h1>{{ isset($party_label) ? 'Subsidiary ledger — party activity' : 'General ledger — account activity' }}</h1>@isset($party_label)<p class="muted">Party: {{ $party_label }} · {{ strtoupper($party_type) }} #{{ $party_id }}</p>@endisset<p class="muted">Posted journals only. Opening and running balances use exact stored base-currency decimal values; original transaction currency and exchange-rate snapshots remain visible.</p>
<section class="panel"><form method="get" action="{{ isset($party_label) ? route('admin.accounting.subsidiary-ledger') : route('admin.accounting.general-ledger') }}">@isset($party_label)<input type="hidden" name="party_type" value="{{ $party_type }}"><input type="hidden" name="party_id" value="{{ $party_id }}">@endisset<div class="grid">
<label>Posting account<select name="account_id" required>@foreach($accounts as $item)<option value="{{ $item->id }}" @selected($item->id === $account->id)>{{ $item->code }} — {{ $item->name }}</option>@endforeach</select></label>
<label>From date<input type="date" name="from" value="{{ $from }}"></label><label>To date<input type="date" name="to" value="{{ $to }}"></label>
</div><button type="submit">Show ledger</button></form></section>
<section class="panel"><h2>{{ $account->code }} — {{ $account->name }}</h2><p class="muted">Class: {{ $account->account_class }} · Normal balance: {{ $account->normal_balance }} · Dates: {{ $from ?: 'Beginning' }} to {{ $to ?: 'Latest posted entry' }}</p>
<div class="summary">
<div class="tile"><small>Opening balance</small><div class="amount"><strong>{{ $opening_balance }}</strong> {{ $opening_side === 'balanced' ? '' : strtoupper($opening_side) }}</div><small>Dr {{ $opening_debit }} / Cr {{ $opening_credit }}</small></div>
<div class="tile"><small>Period debits</small><div class="amount"><strong>{{ $period_debit }}</strong></div></div>
<div class="tile"><small>Period credits</small><div class="amount"><strong>{{ $period_credit }}</strong></div></div>
<div class="tile"><small>Closing balance</small><div class="amount"><strong>{{ $closing_balance }}</strong> {{ $closing_side === 'balanced' ? '' : strtoupper($closing_side) }}</div></div>
</div>
<div class="scroll"><table><thead><tr><th>Date</th><th>Journal</th><th>Memo</th><th>Currency</th><th>Debit</th><th>Credit</th><th>Base debit</th><th>Base credit</th><th>Rate</th><th>Running balance</th><th>Documents</th></tr></thead><tbody>
@forelse($rows as $row)<tr><td>{{ $row->accounting_date }}</td><td>{{ $row->journal_number }}</td><td>{{ $row->line_description ?: $row->journal_description }}</td><td>{{ $row->currency_code }}</td><td class="amount">{{ $row->debit }}</td><td class="amount">{{ $row->credit }}</td><td class="amount">{{ $row->base_debit }}</td><td class="amount">{{ $row->base_credit }}</td><td class="amount">{{ $row->exchange_rate }}</td><td class="amount">{{ $row->running_balance }} {{ $row->running_balance_side === 'balanced' ? '' : strtoupper($row->running_balance_side) }}</td><td><details><summary>Attach / view</summary>@include('admin.documents._attachment', ['entityType' => 'accounting_journal', 'entityId' => $row->journal_id, 'attachedDocuments' => $journalDocuments->get($row->journal_id, collect()), 'folders' => collect()])</details></td></tr>@empty<tr><td colspan="11">No posted journal lines match this account and date range.</td></tr>@endforelse
</tbody></table></div></section>
</main></body></html>
