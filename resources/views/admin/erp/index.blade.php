<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>NEXORA GLOBAL — ERP integration hub</title>
<style>
body{font-family:system-ui,-apple-system,Segoe UI,sans-serif;margin:0;background:#f4f6f9;color:#182230}header{background:#152238;color:#fff;padding:18px 5%;display:flex;justify-content:space-between}main{max-width:1200px;margin:26px auto;padding:0 18px}.card{background:#fff;border:1px solid #e3e8ef;border-radius:10px;padding:18px;margin:16px 0;overflow:auto}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:10px}label{display:block;font-size:13px;color:#475467;margin:7px 0 3px}input,select{box-sizing:border-box;width:100%;padding:8px;border:1px solid #cbd5e1;border-radius:6px}button,.button{display:inline-block;padding:8px 12px;border:0;border-radius:6px;background:#1d5eaa;color:#fff;text-decoration:none;cursor:pointer;margin:3px}table{width:100%;border-collapse:collapse;min-width:720px}th,td{text-align:left;padding:9px;border-bottom:1px solid #e8edf2;font-size:14px}.muted{color:#667085;font-size:13px}.status{background:#e8f5ed;padding:12px;border-radius:7px;margin:12px 0}.error{background:#fff0ef;padding:12px;border-radius:7px;margin:12px 0}.inline{display:inline-block}.pill{padding:3px 7px;background:#edf2f7;border-radius:12px;font-size:12px}
</style>
</head>
<body>
<header><strong>NEXORA GLOBAL / ERP Integration Hub</strong><a style="color:white" href="{{ route('admin.dashboard') }}">Admin dashboard</a></header>
<main>
<h1>Accounting ERP integrations</h1>
<p class="muted">Sepidar System and Hamkaran System Rahkaran are managed as separate connectors. Credentials are encrypted at rest. No production document is posted until the licensed API contract and mappings are verified.</p>
@if(session('status'))<div class="status">{{ session('status') }}</div>@endif
@if(session('error'))<div class="error">{{ session('error') }}</div>@endif

<section class="card">
<h2>Add ERP connection</h2>
<form method="post" action="{{ route('admin.erp.connections.store') }}">@csrf
<div class="grid">
<div><label>Connection code</label><input name="code" required placeholder="sepidar_head_office"></div>
<div><label>Provider</label><select name="provider_code" required><option value="sepidar">Sepidar System</option><option value="rahkaran">Hamkaran System — Rahkaran ERP</option></select></div>
<div><label>Display name</label><input name="name" required></div>
<div><label>API base URL</label><input name="base_url" type="url" placeholder="http://ERP-SERVER:PORT"></div>
<div><label>API version / generation</label><input name="api_version" placeholder="Use the licensed installed version"></div>
<div><label>Company / tenant identifier</label><input name="company_identifier"></div>
<div><label>Username</label><input name="username" autocomplete="off"></div>
<div><label>Password</label><input name="password" type="password" autocomplete="new-password"></div>
<div><label>Bearer token (Rahkaran gateway, if applicable)</label><input name="access_token" type="password" autocomplete="new-password"></div>
<div><label>Rahkaran health-check path (vendor supplied)</label><input name="health_check_path" placeholder="e.g. exact path from implementation docs"></div>
</div><button type="submit">Save connection</button>
</form>
</section>

@foreach($connections as $connection)
<section class="card">
<h2>{{ $connection->name }} <span class="pill">{{ $connection->provider_code }}</span> <span class="pill">{{ $connection->status }}</span></h2>
<p class="muted">Code: {{ $connection->code }} · API: {{ $connection->base_url ?: 'Not configured' }} · Pending/review jobs: {{ $connection->queued_jobs_count }} · Last verified: {{ $connection->last_verified_at?->format('Y-m-d H:i') ?? 'Never' }}</p>
<form method="post" action="{{ route('admin.erp.connections.verify',$connection) }}" class="inline">@csrf<button type="submit">Test connection</button></form>
<details><summary>Update connection settings</summary>
<form method="post" action="{{ route('admin.erp.connections.update',$connection) }}">@csrf @method('put')
<div class="grid">
<div><label>Name</label><input name="name" value="{{ $connection->name }}" required></div>
<div><label>Base URL</label><input name="base_url" type="url" value="{{ $connection->base_url }}"></div>
<div><label>API version</label><input name="api_version" value="{{ $connection->api_version }}"></div>
<div><label>Company / tenant</label><input name="company_identifier" value="{{ $connection->company_identifier }}"></div>
<div><label>New username (leave blank to keep)</label><input name="username" autocomplete="off"></div>
<div><label>New password (leave blank to keep)</label><input name="password" type="password" autocomplete="new-password"></div>
<div><label>New access token (leave blank to keep)</label><input name="access_token" type="password" autocomplete="new-password"></div>
<div><label>Rahkaran health path</label><input name="health_check_path" value="{{ data_get($connection->settings,'health_check_path') }}"></div>
</div><button type="submit">Update settings</button></form>
</details>
<h3>External code mappings</h3>
<p class="muted">Map each ledger account and currency to the exact code in this ERP. Vendor dimensions are required for vendor-level ledger lines.</p>
<form method="post" action="{{ route('admin.erp.mappings.store',$connection) }}">@csrf
<div class="grid">
<div><label>Entity type</label><select name="entity_type"><option value="ledger_account">Ledger account</option><option value="currency">Currency</option><option value="vendor">Vendor / detail party</option><option value="customer">Customer</option><option value="product">Product / item</option><option value="warehouse">Warehouse</option><option value="tax_code">Tax code</option><option value="cost_center">Cost center</option></select></div>
<div><label>NEXORA local key</label><input name="local_key" required placeholder="e.g. VENDOR_PAYABLE or USD or 25"></div>
<div><label>ERP external code</label><input name="external_key" required></div>
</div><button type="submit">Save mapping</button></form>
@if($connection->mappings->isNotEmpty())
<table><thead><tr><th>Type</th><th>NEXORA key</th><th>ERP key</th><th></th></tr></thead><tbody>
@foreach($connection->mappings as $mapping)<tr><td>{{ $mapping->entity_type }}</td><td>{{ $mapping->local_key }}</td><td>{{ $mapping->external_key }}</td><td><form method="post" action="{{ route('admin.erp.mappings.delete',$mapping) }}">@csrf @method('delete')<button type="submit">Delete</button></form></td></tr>@endforeach
</tbody></table>
@endif
</section>
@endforeach

<section class="card">
<h2>Ledger journal export queue</h2>
<p class="muted">Create immutable, hashed export snapshots. A journal is blocked until every account, currency and vendor detail has an external mapping.</p>
@forelse($transactions as $transaction)
<div style="padding:8px 0;border-bottom:1px solid #eee">
<strong>{{ $transaction->transaction_number }}</strong> · {{ $transaction->description }} · {{ $transaction->posted_at?->format('Y-m-d') }}
@foreach($connections->where('status','verified') as $connection)
<form method="post" action="{{ route('admin.erp.journals.queue',[$connection,$transaction]) }}" class="inline">@csrf<button type="submit">Queue for {{ $connection->provider_code }}</button></form>
@endforeach
</div>
@empty<p class="muted">No ledger journals yet.</p>@endforelse
</section>

<section class="card">
<h2>Recent ERP jobs</h2>
<table><thead><tr><th>ID</th><th>Connection</th><th>Operation</th><th>Local key</th><th>Status</th><th>Attempts</th><th>Message</th><th>Actions</th></tr></thead><tbody>
@forelse($jobs as $job)
<tr><td>{{ $job->id }}</td><td>{{ $job->connection->name }}</td><td>{{ $job->operation }}</td><td>{{ $job->local_key }}</td><td>{{ $job->status }}</td><td>{{ $job->attempt_count }}</td><td>{{ $job->last_error_message ?? '—' }}</td><td><a class="button" href="{{ route('admin.erp.jobs.download',$job) }}">Download JSON</a>@if(in_array($job->status,['queued','requires_review','failed']))<form method="post" action="{{ route('admin.erp.jobs.dispatch',$job) }}" class="inline">@csrf<button type="submit">Attempt dispatch</button></form>@endif</td></tr>
@empty<tr><td colspan="8">No ERP export jobs created.</td></tr>@endforelse
</tbody></table>
</section>
</main>
</body></html>
