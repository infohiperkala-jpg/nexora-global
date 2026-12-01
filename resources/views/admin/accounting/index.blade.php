<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Native accounting — NEXORA GLOBAL</title>
<style>body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:1250px;margin:28px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px;margin:16px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}input,select{box-sizing:border-box;width:100%;padding:9px;border:1px solid #cbd5e1;border-radius:6px;margin:5px 0 12px}button{padding:9px 13px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:9px;border-bottom:1px solid #e8edf2;font-size:14px}.muted{color:#667085}.status{background:#e8f5ed;padding:12px;border-radius:8px}.pill{padding:3px 8px;border-radius:20px;background:#edf2f7;font-size:12px}</style></head>
<body><header><strong>NEXORA GLOBAL / Native accounting</strong> · <a style="color:white" href="{{ route('admin.dashboard') }}">Dashboard</a></header><main>
<h1>Native accounting engine</h1><p class="muted">Independent accounting module. No external accounting software or connector is required.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="panel"><strong>Please correct:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<section class="panel"><h2>Chart of accounts</h2><form method="post" action="{{ route('admin.accounting.accounts.store') }}">@csrf
<div class="grid"><label>Account code<input name="code" maxlength="40" required></label><label>Account name<input name="name" maxlength="160" required></label>
<label>Parent account<select name="parent_id"><option value="">Top level</option>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->code }} — {{ $account->name }}</option>@endforeach</select></label>
<label>Account class<select name="account_class">@foreach(['asset'=>'Asset','liability'=>'Liability','equity'=>'Equity','revenue'=>'Revenue','expense'=>'Expense','cost'=>'Cost'] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<label>Normal balance<select name="normal_balance"><option value="debit">Debit</option><option value="credit">Credit</option></select></label>
<label>Posting account<select name="allows_posting"><option value="1">Yes</option><option value="0">No — group account</option></select></label></div><button type="submit">Create account</button></form>
<table><thead><tr><th>Code</th><th>Account</th><th>Parent</th><th>Class</th><th>Level</th><th>Posting</th><th>Status</th></tr></thead><tbody>
@forelse($accounts as $account)<tr><td>{{ $account->code }}</td><td>{{ $account->name }}</td><td>{{ $account->parent?->code ?? '—' }}</td><td>{{ $account->account_class }}</td><td>{{ $account->level }}</td><td>{{ $account->allows_posting ? 'Yes' : 'No' }}</td><td>{{ $account->is_active ? 'Active' : 'Inactive' }}</td></tr>@empty<tr><td colspan="7">No accounts created yet.</td></tr>@endforelse
</tbody></table></section>
<section class="panel"><h2>Fiscal years and periods</h2><form method="post" action="{{ route('admin.accounting.fiscal-years.store') }}">@csrf
<div class="grid"><label>Code<input name="code" placeholder="FY-2026" required></label><label>Name<input name="name" placeholder="Fiscal year 2026" required></label><label>Start date<input type="date" name="starts_on" required></label><label>End date<input type="date" name="ends_on" required></label></div><button type="submit">Create fiscal year and monthly periods</button></form>
<table><thead><tr><th>Code</th><th>Name</th><th>Dates</th><th>Periods</th><th>Journals</th><th>Status</th></tr></thead><tbody>@forelse($fiscalYears as $year)<tr><td>{{ $year->code }}</td><td>{{ $year->name }}</td><td>{{ $year->starts_on->format('Y-m-d') }} — {{ $year->ends_on->format('Y-m-d') }}</td><td>{{ $year->periods_count }}</td><td>{{ $year->journals_count }}</td><td><span class="pill">{{ $year->status }}</span></td></tr>@empty<tr><td colspan="6">No fiscal years configured.</td></tr>@endforelse</tbody></table></section>
<section class="panel"><h2>New journal draft</h2><p class="muted">Enter at least two lines. Base-currency values and exchange-rate snapshots are stored exactly as entered; posting is allowed only when total base debits equal total base credits.</p>
<form method="post" action="{{ route('admin.accounting.journals.store') }}">@csrf
<div class="grid"><label>Journal number<input name="journal_number" maxlength="50" placeholder="JV-2026-0001" required></label>
<label>Open period<select name="period_id" required><option value="">Select period</option>@foreach($periods as $period)<option value="{{ $period->id }}">{{ $period->fiscalYear->code }} / {{ $period->name }} ({{ $period->starts_on->format('Y-m-d') }} — {{ $period->ends_on->format('Y-m-d') }})</option>@endforeach</select></label>
<label>Document date<input type="date" name="document_date" required></label><label>Accounting date<input type="date" name="accounting_date" required></label>
<label style="grid-column:1/-1">Description<input name="description" maxlength="255" required></label></div>
<div class="grid">@for($i=0;$i<2;$i++)<div style="border:1px solid #e2e8f0;border-radius:8px;padding:12px"><strong>Line {{ $i+1 }}</strong>
<label>Account<select name="lines[{{ $i }}][account_id]" required><option value="">Select posting account</option>@foreach($accounts->where('allows_posting', true)->where('is_active', true) as $account)<option value="{{ $account->id }}">{{ $account->code }} — {{ $account->name }}</option>@endforeach</select></label>
<label>Currency<input name="lines[{{ $i }}][currency_code]" value="USD" maxlength="3" required></label>
<label>Debit<input type="number" step="0.000000001" min="0" name="lines[{{ $i }}][debit]" value="{{ $i===0 ? '0' : '0' }}" required></label>
<label>Credit<input type="number" step="0.000000001" min="0" name="lines[{{ $i }}][credit]" value="0" required></label>
<label>Base debit<input type="number" step="0.000000001" min="0" name="lines[{{ $i }}][base_debit]" value="0" required></label>
<label>Base credit<input type="number" step="0.000000001" min="0" name="lines[{{ $i }}][base_credit]" value="0" required></label>
<label>Exchange rate<input type="number" step="0.000000000001" min="0.000000000001" name="lines[{{ $i }}][exchange_rate]" value="1" required></label>
<label>Line memo<input name="lines[{{ $i }}][description]" maxlength="255"></label></div>@endfor</div>
<button type="submit">Save draft journal</button></form></section><section class="panel"><h2>Trial balance · posted journals · base currency</h2><p class="muted">Only posted journal lines are included. Drafts are excluded. Values are aggregated using the historical base-currency snapshots stored on each line.</p>
<table><thead><tr><th>Account code</th><th>Account</th><th>Class</th><th>Debit total</th><th>Credit total</th></tr></thead><tbody>
@forelse($trialBalance as $row)<tr><td>{{ $row->code }}</td><td>{{ $row->name }}</td><td>{{ $row->account_class }}</td><td>{{ number_format((float) $row->debit_total, 2, '.', ',') }}</td><td>{{ number_format((float) $row->credit_total, 2, '.', ',') }}</td></tr>@empty<tr><td colspan="5">No posted accounting activity.</td></tr>@endforelse
<tr><th colspan="3">Grand totals</th><th>{{ number_format((float) ($trialBalanceTotals->debit_total ?? 0), 2, '.', ',') }}</th><th>{{ number_format((float) ($trialBalanceTotals->credit_total ?? 0), 2, '.', ',') }}</th></tr>
</tbody></table></section>
<section class="panel"><h2>Recent journals</h2><table><thead><tr><th>Number</th><th>Date</th><th>Description</th><th>Period</th><th>Status</th><th>Action</th></tr></thead><tbody>
@forelse($journals as $journal)<tr><td>{{ $journal->journal_number }}</td><td>{{ $journal->accounting_date->format('Y-m-d') }}</td><td>{{ $journal->description }}</td><td>{{ $journal->period?->name }}</td><td>{{ $journal->status }}</td><td>@if($journal->status === 'draft')<form method="post" action="{{ route('admin.accounting.journals.post', $journal) }}">@csrf<button type="submit">Post & lock</button></form>@else Locked @endif</td></tr>@empty<tr><td colspan="6">No journals yet. Journal entry screen is the next accounting module.</td></tr>@endforelse
</tbody></table></section>
</main></body></html>
