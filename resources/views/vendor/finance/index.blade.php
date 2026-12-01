<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Seller finance — NEXORA GLOBAL</title>
<style>body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:1100px;margin:28px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px;margin:16px 0}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px}.muted{color:#667085}input,select{padding:9px;border:1px solid #cbd5e1;border-radius:6px;max-width:100%}button{padding:9px 14px;border:0;border-radius:6px;background:#1d5eaa;color:white}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:10px;border-bottom:1px solid #e8edf2}.status{background:#e8f5ed;padding:12px;border-radius:8px}</style></head>
<body><header><strong>NEXORA GLOBAL / Seller finance</strong> · <a style="color:white" href="{{ route('vendor.products.index') }}">Products</a></header><main>
<h1>Finance & withdrawals</h1><p class="muted">Balances are calculated from posted ledger entries only. Pending and approved withdrawal requests reduce the amount available to request.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<div class="grid">@foreach($currencies as $currency)<section class="panel"><div class="muted">{{ $currency->code }} ledger balance</div><h2>{{ number_format((float)$balances[$currency->code]['ledger'], 2) }}</h2><div class="muted">Available: {{ number_format((float)$balances[$currency->code]['available'], 2) }}</div></section>@endforeach</div>
<section class="panel"><h2>Request a withdrawal</h2><form method="post" action="{{ route('vendor.finance.withdrawals.store') }}">@csrf
<p><label>Amount<br><input name="amount" required inputmode="decimal" pattern="[0-9]+([.][0-9]{1,9})?" placeholder="0.00" value="{{ old('amount') }}"></label></p>
<p><label>Currency<br><select name="currency_code" required>@foreach($currencies as $currency)<option value="{{ $currency->code }}">{{ $currency->code }}</option>@endforeach</select></label></p>
<p><label>Note (optional)<br><input name="vendor_note" maxlength="500" value="{{ old('vendor_note') }}"></label></p>
<button type="submit">Submit request</button></form>
@error('amount')<p>{{ $message }}</p>@enderror</section>
<section class="panel"><h2>Withdrawal history</h2><div style="overflow-x:auto"><table><thead><tr><th>Request</th><th>Amount</th><th>Status</th><th>Submitted</th><th>Reference</th></tr></thead><tbody>
@forelse($requests as $item)<tr><td>{{ $item->request_number }}</td><td>{{ $item->currency_code }} {{ number_format((float)$item->amount,2) }}</td><td>{{ str_replace('_',' ',$item->status) }}</td><td>{{ $item->created_at?->format('Y-m-d H:i') }}</td><td>{{ $item->payout_reference ?? '—' }}</td></tr>@empty<tr><td colspan="5">No withdrawal requests yet.</td></tr>@endforelse
</tbody></table></div>{{ $requests->links() }}</section></main></body></html>
