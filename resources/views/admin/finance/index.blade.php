<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Finance operations — NEXORA GLOBAL</title>
<style>body{font-family:system-ui,sans-serif;background:#f4f6f9;color:#182230;margin:0}header{background:#152238;color:white;padding:18px 5%}main{max-width:1200px;margin:28px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:18px;margin:16px 0}.muted{color:#667085}input,select{padding:8px;border:1px solid #cbd5e1;border-radius:6px;max-width:100%}button{padding:8px 12px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer}.danger{background:#a83232}table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:9px;border-bottom:1px solid #e8edf2;font-size:14px}form{display:inline-block;margin:3px}.status{background:#e8f5ed;padding:12px;border-radius:8px}</style></head>
<body><header><strong>NEXORA GLOBAL / Finance operations</strong> · <a style="color:white" href="{{ route('admin.dashboard') }}">Dashboard</a></header><main>
<h1>Finance operations</h1><p class="muted">Commission configuration, withdrawal review and posted ledger activity. No payment provider is activated or called from this screen.</p>
@if(session('status'))<p class="status">{{ session('status') }}</p>@endif
<section class="panel"><h2>Platform commission</h2><p>Current default: {{ number_format(($platformRule?->commission_bps ?? 1000)/100,2) }}%</p>
<form method="post" action="{{ route('admin.finance.commissions.store') }}">@csrf
<label>Vendor override (leave blank for platform default) <select name="vendor_profile_id"><option value="">Platform default</option>@foreach($vendors as $vendor)<option value="{{ $vendor->id }}">{{ $vendor->business_name }}</option>@endforeach</select></label>
<label>Commission % <input name="commission_percent" type="number" min="0" max="100" step="0.01" required value="{{ number_format(($platformRule?->commission_bps ?? 1000)/100,2,'.','') }}"></label>
<label>Effective from <input name="effective_from" type="datetime-local"></label><button type="submit">Save rule</button></form>
<p class="muted">Rules are stored in basis points. The current order lifecycle does not yet post seller earnings, so changing this rule does not create or alter any balance.</p>
<h3>Vendor overrides</h3><table><thead><tr><th>Vendor</th><th>Rate</th><th>Effective</th></tr></thead><tbody>@forelse($vendorRules as $rule)<tr><td>{{ $rule->vendorProfile?->business_name ?? 'Deleted vendor' }}</td><td>{{ number_format($rule->commission_bps/100,2) }}%</td><td>{{ $rule->effective_from?->format('Y-m-d H:i') ?? 'Immediately' }}</td></tr>@empty<tr><td colspan="3">No vendor overrides.</td></tr>@endforelse</tbody></table>{{ $vendorRules->links() }}</section>
<section class="panel"><h2>Withdrawal requests</h2><div style="overflow-x:auto"><table><thead><tr><th>Request</th><th>Vendor</th><th>Amount</th><th>Status</th><th>Submitted</th><th>Actions</th></tr></thead><tbody>
@forelse($withdrawals as $item)<tr><td>{{ $item->request_number }}<br><small>{{ $item->vendor_note }}</small></td><td>{{ $item->vendorProfile?->business_name }}</td><td>{{ $item->currency_code }} {{ number_format((float)$item->amount,2) }}</td><td>{{ $item->status }}</td><td>{{ $item->created_at?->format('Y-m-d H:i') }}</td><td>
@if($item->status === 'requested')
<form method="post" action="{{ route('admin.finance.withdrawals.review',$item) }}">@csrf<input type="hidden" name="decision" value="approve"><input name="admin_note" maxlength="500" placeholder="Note"><button>Approve</button></form>
<form method="post" action="{{ route('admin.finance.withdrawals.review',$item) }}">@csrf<input type="hidden" name="decision" value="reject"><input name="admin_note" maxlength="500" placeholder="Reason"><button class="danger">Reject</button></form>
@elseif($item->status === 'approved')
<form method="post" action="{{ route('admin.finance.withdrawals.paid',$item) }}">@csrf<input name="payout_reference" required minlength="4" maxlength="190" placeholder="External payout reference"><button>Record paid</button></form>
@else
{{ $item->payout_reference ?? $item->admin_note ?? '—' }}
@endif
</td></tr>@empty<tr><td colspan="6">No requests.</td></tr>@endforelse</tbody></table></div>{{ $withdrawals->links() }}</section>
<section class="panel"><h2>Recent ledger transactions</h2><div style="overflow-x:auto"><table><thead><tr><th>Number</th><th>Description</th><th>Posted</th><th>Entries</th></tr></thead><tbody>
@forelse($transactions as $transaction)<tr><td>{{ $transaction->transaction_number }}</td><td>{{ $transaction->description }}</td><td>{{ $transaction->posted_at?->format('Y-m-d H:i') }}</td><td>@foreach($transaction->entries as $entry)<div>{{ $entry->account?->code }} · {{ $entry->vendorProfile?->business_name ?? 'Platform' }} · {{ $entry->currency_code }} D {{ $entry->debit }} / C {{ $entry->credit }}</div>@endforeach</td></tr>@empty<tr><td colspan="4">No posted ledger transactions.</td></tr>@endforelse</tbody></table></div></section>
</main></body></html>
