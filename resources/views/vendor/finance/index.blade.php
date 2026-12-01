<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Seller finance — NEXORA GLOBAL</title>
<link rel="stylesheet" href="{{ asset('css/vendor/finance.css') }}"></head>
<body><header><strong>NEXORA GLOBAL / Seller finance</strong> · <a style="color:white" href="{{ route('vendor.products.index') }}">Products</a></header><main>
<h1>Finance & withdrawals</h1><p class="muted">Balances are calculated from posted ledger entries only. Pending and approved withdrawal requests reduce the amount available to request.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<div class="grid">@foreach($currencies as $currency)<section class="panel"><div class="muted">{{ $currency->code }} ledger balance</div><h2>{{ $balances[$currency->code]['ledger'] }}</h2><div class="muted">Available: {{ $balances[$currency->code]['available'] }}</div></section>@endforeach</div>
<section class="panel"><h2>Request a withdrawal</h2><form method="post" enctype="multipart/form-data" action="{{ route('vendor.finance.withdrawals.store') }}">@csrf
<p><label>Amount<br><input name="amount" required inputmode="decimal" pattern="[0-9]+([.][0-9]{1,9})?" placeholder="0.00" value="{{ old('amount') }}"></label></p>
<p><label>Currency<br><select name="currency_code" required>@foreach($currencies as $currency)<option value="{{ $currency->code }}">{{ $currency->code }}</option>@endforeach</select></label></p>
<p><label>Note (optional)<br><input name="vendor_note" maxlength="500" value="{{ old('vendor_note') }}"></label></p>
<p><label>Supporting document / bank details (optional)<br><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt"></label></p>
<button type="submit">Submit request</button></form>
@error('amount')<p>{{ $message }}</p>@enderror</section>
<section class="panel"><h2>Withdrawal history</h2><div style="overflow-x:auto"><table><thead><tr><th>Request</th><th>Amount</th><th>Status</th><th>Submitted</th><th>Reference</th></tr></thead><tbody>
@forelse($requests as $item)<tr><td>{{ $item->request_number }}</td><td>{{ $item->currency_code }} {{ $item->amount }}</td><td>{{ str_replace('_',' ',$item->status) }}</td><td>{{ $item->created_at?->format('Y-m-d H:i') }}</td><td>{{ $item->payout_reference ?? '—' }}@foreach($withdrawalDocuments->get($item->id,collect()) as $doc)<div><a href="{{ route('account.documents.download',$doc->id) }}">{{ $doc->title }} — {{ $doc->original_name }}</a></div>@endforeach</td></tr>@empty<tr><td colspan="5">No withdrawal requests yet.</td></tr>@endforelse
</tbody></table></div>{{ $requests->links() }}</section></main></body></html>
