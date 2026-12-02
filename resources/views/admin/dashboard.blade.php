<!doctype html>
<html lang="{{ str_replace("_", "-", app()->getLocale()) }}" dir="{{ in_array(substr(app()->getLocale(), 0, 2), ["fa", "ar", "he", "ur"], true) ? "rtl" : "ltr" }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>NEXORA GLOBAL — {{ __('Administration') }}</title>
    <link rel="stylesheet" href="{{ asset('css/admin/dashboard.css') }}">
    <link rel="stylesheet" href="{{ asset('css/nexora-theme.css') }}">
    <link rel="stylesheet" href="{{ asset('css/nexora-admin.css') }}">
</head>
<body>
<header>
    <strong>NEXORA GLOBAL / {{ __('Admin') }}</strong>
    <span>{{ auth()->user()->name }} · <a style="color:inherit" href="{{ route('home') }}">{{ __('Website') }}</a> <button class="theme-toggle" type="button" data-theme-toggle aria-pressed="false"><span data-theme-label>حالت تیره</span></button></span>
</header>
<main>
    <h1>{{ __('Administration dashboard') }}</h1>
    <nav class="admin-shortcuts" aria-label="{{ __('Administration tools') }}">
        <a class="admin-shortcut" href="{{ route('admin.products.index') }}">{{ __('Review products') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.categories.index') }}">{{ __('Manage categories') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.settings.index') }}">{{ __('Platform settings') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.locales-currencies.index') }}">{{ __('Languages & currencies') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.cms.index') }}">{{ __('Content studio') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.media.index') }}">{{ __('Media library') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.finance.index') }}">{{ __('Finance operations') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.customers.index') }}">{{ __('Customer 360') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.documents.index') }}">{{ __('Digital archive') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.tickets.index') }}">{{ __('Support tickets') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.accounting.index') }}">{{ __('Native accounting') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.credit.index') }}">{{ __('Credit & installments') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.fulfillments.index') }}">{{ __('Delivery operations') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.returns.index') }}">{{ __('Returns review') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.inventory-reconciliation.index') }}">{{ __('Inventory reconciliation') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.inventory-adjustments.index') }}">{{ __('Inventory adjustment approvals') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.workflows.index') }}">{{ __('Workflow designer') }}</a>
        <a class="admin-shortcut" href="{{ route('admin.version-updates.index') }}">{{ __('Version updates') }}</a>
    </nav>
    <p class="muted">{{ __('Platform overview and vendor application review.') }}</p>
    @if (session('status')) <div class="status">{{ session('status') }}</div> @endif
    <section class="grid">
        <div class="card"><div class="muted">{{ __('Registered users') }}</div><div class="number">{{ $userCount }}</div></div>
        <div class="card"><div class="muted">{{ __('Vendor profiles') }}</div><div class="number">{{ $vendorCount }}</div></div>
        <div class="card"><div class="muted">{{ __('Pending review') }}</div><div class="number">{{ $pendingVendors->count() }}</div></div>
    </section>
    <section class="card">
        <h2>{{ __('Vendor applications awaiting review') }}</h2>
        @if ($pendingVendors->isEmpty())
            <p class="muted">{{ __('No pending applications.') }}</p>
        @else
            <table>
                <thead><tr><th>{{ __('Business') }}</th><th>{{ __('Applicant') }}</th><th>{{ __('Country') }}</th><th>{{ __('Actions') }}</th></tr></thead>
                <tbody>
                @foreach ($pendingVendors as $vendor)
                    <tr>
                        <td>{{ $vendor->business_name }}</td>
                        <td>{{ $vendor->user->email }}</td>
                        <td>{{ $vendor->country_code ?? '—' }}</td>
                        <td>
                            <form method="post" action="{{ route('admin.vendors.approve', $vendor) }}">@csrf<button type="submit">{{ __('Approve') }}</button></form>
                            <form method="post" action="{{ route('admin.vendors.reject', $vendor) }}">@csrf
                                <input name="reason" required minlength="5" maxlength="1000" placeholder="{{ __('Reason for rejection') }}">
                                <button class="danger" type="submit">{{ __('Reject') }}</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
    <section class="card">
        <h2>{{ __('Recent administrative activity') }}</h2>
        @forelse ($recentActivity as $entry)
            <p>{{ $entry->created_at?->format('Y-m-d H:i') }} — {{ $entry->actor?->email ?? 'System' }} — {{ $entry->action }}</p>
        @empty
            <p class="muted">{{ __('No activity recorded yet.') }}</p>
        @endforelse
    </section>
    <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">{{ __('Sign out') }}</button></form>
</main>
<script src="{{ asset('js/nexora-theme.js') }}" defer></script>
</body>
</html>
