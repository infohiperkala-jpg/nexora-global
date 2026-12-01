<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NEXORA GLOBAL — Administration</title>
    <style>
        body{font-family:system-ui,-apple-system,Segoe UI,sans-serif;margin:0;background:#f4f6f9;color:#182230}
        header{background:#152238;color:#fff;padding:18px 5%;display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap}
        main{max-width:1100px;margin:28px auto;padding:0 18px}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:16px}
        .card{background:#fff;border:1px solid #e3e8ef;border-radius:10px;padding:18px;margin-bottom:18px}
        h1,h2{margin-top:0} .number{font-size:30px;font-weight:700}
        table{width:100%;border-collapse:collapse} th,td{text-align:left;padding:11px;border-bottom:1px solid #e8edf2}
        button{padding:8px 12px;border:0;border-radius:6px;background:#1d5eaa;color:white;cursor:pointer}
        .danger{background:#a83232} .muted{color:#667085}
        .status{padding:12px;background:#e8f5ed;border-radius:8px;margin-bottom:16px}
        form{display:inline-block;margin:3px} input{padding:7px;max-width:180px}
        @media(max-width:600px){table{font-size:13px}th,td{padding:7px}}
    </style>
</head>
<body>
<header>
    <strong>NEXORA GLOBAL / Admin</strong>
    <span>{{ auth()->user()->name }} · <a style="color:#fff" href="{{ route('home') }}">Website</a></span>
</header>
<main>
    <h1>Administration dashboard</h1>
    <p><a href="{{ route('admin.products.index') }}">Review products</a> · <a href="{{ route('admin.categories.index') }}">Manage categories</a> · <a href="{{ route('admin.settings.index') }}">Platform settings</a> · <a href="{{ route('admin.locales-currencies.index') }}">Languages & currencies</a> · <a href="{{ route('admin.cms.index') }}">Content studio</a> · <a href="{{ route('admin.media.index') }}">Media library</a> · <a href="{{ route('admin.finance.index') }}">Finance operations</a> · <a href="{{ route('admin.erp.index') }}">Accounting ERP integrations</a> · <a href="{{ route('admin.fulfillments.index') }}">Delivery operations</a> · <a href="{{ route('admin.returns.index') }}">Returns review</a> · <a href="{{ route('admin.workflows.index') }}">Workflow designer</a></p>
    <p class="muted">Platform overview and vendor application review.</p>
    @if (session('status')) <div class="status">{{ session('status') }}</div> @endif
    <section class="grid">
        <div class="card"><div class="muted">Registered users</div><div class="number">{{ $userCount }}</div></div>
        <div class="card"><div class="muted">Vendor profiles</div><div class="number">{{ $vendorCount }}</div></div>
        <div class="card"><div class="muted">Pending review</div><div class="number">{{ $pendingVendors->count() }}</div></div>
    </section>
    <section class="card">
        <h2>Vendor applications awaiting review</h2>
        @if ($pendingVendors->isEmpty())
            <p class="muted">No pending applications.</p>
        @else
            <table>
                <thead><tr><th>Business</th><th>Applicant</th><th>Country</th><th>Actions</th></tr></thead>
                <tbody>
                @foreach ($pendingVendors as $vendor)
                    <tr>
                        <td>{{ $vendor->business_name }}</td>
                        <td>{{ $vendor->user->email }}</td>
                        <td>{{ $vendor->country_code ?? '—' }}</td>
                        <td>
                            <form method="post" action="{{ route('admin.vendors.approve', $vendor) }}">@csrf<button type="submit">Approve</button></form>
                            <form method="post" action="{{ route('admin.vendors.reject', $vendor) }}">@csrf
                                <input name="reason" required minlength="5" maxlength="1000" placeholder="Reason for rejection">
                                <button class="danger" type="submit">Reject</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="card">
        <h2>Recent administrative activity</h2>
        @forelse ($recentActivity as $entry)
            <p>{{ $entry->created_at?->format('Y-m-d H:i') }} — {{ $entry->actor?->email ?? 'System' }} — {{ $entry->action }}</p>
        @empty
            <p class="muted">No activity recorded yet.</p>
        @endforelse
    </section>
    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
</main>
</body>
</html>
