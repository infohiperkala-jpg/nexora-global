<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Finance operations — NEXORA GLOBAL</title>
<link rel="stylesheet" href="{{ asset('css/admin/finance.css') }}"><link rel="stylesheet" href="{{ asset('css/admin/digital-archive.css') }}"></head>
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
@forelse($withdrawals as $item)<tr><td>{{ $item->request_number }}<br><small>{{ $item->vendor_note }}</small><details><summary>Documents ({{ $withdrawalDocuments->get($item->id,collect())->count() }})</summary>@include('admin.documents._attachment',['entityType'=>'vendor_withdrawal','entityId'=>$item->id,'attachedDocuments'=>$withdrawalDocuments->get($item->id,collect()),'folders'=>collect()])</details></td><td>{{ $item->vendorProfile?->business_name }}</td><td>{{ $item->currency_code }} {{ $item->amount }}</td><td>{{ $item->status }}</td><td>{{ $item->created_at?->format('Y-m-d H:i') }}</td><td>
@if($item->status === 'requested')
<form method="post" action="{{ route('admin.finance.withdrawals.review',$item) }}">@csrf<input type="hidden" name="decision" value="approve"><input name="admin_note" maxlength="500" placeholder="Note"><button>Approve</button></form>
<form method="post" action="{{ route('admin.finance.withdrawals.review',$item) }}">@csrf<input type="hidden" name="decision" value="reject"><input name="admin_note" maxlength="500" placeholder="Reason"><button class="danger">Reject</button></form>
@elseif($item->status === 'approved')
<form method="post" enctype="multipart/form-data" action="{{ route('admin.finance.withdrawals.paid',$item) }}">@csrf<input name="payout_reference" required minlength="4" maxlength="190" placeholder="External payout reference"><input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.csv,.txt"><button>Record paid + bank proof</button></form>
@else
{{ $item->payout_reference ?? $item->admin_note ?? '—' }}
@endif
</td></tr>@empty<tr><td colspan="6">No requests.</td></tr>@endforelse</tbody></table></div>{{ $withdrawals->links() }}</section>
<section class="panel"><h2>Recent ledger transactions</h2><div style="overflow-x:auto"><table><thead><tr><th>Number</th><th>Description</th><th>Posted</th><th>Entries</th></tr></thead><tbody>
@forelse($transactions as $transaction)<tr><td>{{ $transaction->transaction_number }}</td><td>{{ $transaction->description }}</td><td>{{ $transaction->posted_at?->format('Y-m-d H:i') }}</td><td>@foreach($transaction->entries as $entry)<div>{{ $entry->account?->code }} · {{ $entry->vendorProfile?->business_name ?? 'Platform' }} · {{ $entry->currency_code }} D {{ $entry->debit }} / C {{ $entry->credit }}</div>@endforeach</td></tr>@empty<tr><td colspan="4">No posted ledger transactions.</td></tr>@endforelse</tbody></table></div></section>
</main></body></html>
