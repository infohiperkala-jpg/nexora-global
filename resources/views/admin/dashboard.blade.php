<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NEXORA GLOBAL — Administration</title>
    <link rel="stylesheet" href="{{ asset('css/admin/dashboard.css') }}">
</head>
<body>
<header>
    <strong>NEXORA GLOBAL / Admin</strong>
    <span>{{ auth()->user()->name }} · <a style="color:#fff" href="{{ route('home') }}">Website</a></span>
</header>
<main>
    <h1>Administration dashboard</h1>
    <p><a href="{{ route('admin.products.index') }}">Review products</a> · <a href="{{ route('admin.categories.index') }}">Manage categories</a> · <a href="{{ route('admin.settings.index') }}">Platform settings</a> · <a href="{{ route('admin.locales-currencies.index') }}">Languages & currencies</a> · <a href="{{ route('admin.cms.index') }}">Content studio</a> · <a href="{{ route('admin.media.index') }}">Media library</a> · <a href="{{ route('admin.finance.index') }}">Finance operations</a> · <a href="{{ route('admin.customers.index') }}">Customer 360</a> · <a href="{{ route('admin.documents.index') }}">Digital archive</a> · <a href="{{ route('admin.tickets.index') }}">Support tickets</a> · <a href="{{ route('admin.accounting.index') }}">Native accounting</a> · <a href="{{ route('admin.credit.index') }}">Credit & installments</a> · <a href="{{ route('admin.fulfillments.index') }}">Delivery operations</a> · <a href="{{ route('admin.returns.index') }}">Returns review</a> · <a href="{{ route('admin.workflows.index') }}">Workflow designer</a> · <a href="{{ route('admin.version-updates.index') }}">Version updates</a></p>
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
